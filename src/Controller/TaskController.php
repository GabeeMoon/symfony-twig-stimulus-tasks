<?php
namespace App\Controller;

use App\Entity\Task;
use App\Form\TaskType;
use App\Repository\TaskRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\UX\Turbo\TurboBundle;
use Symfony\UX\Turbo\TurboStreamResponse;

/**
 * Server-rendered task board. Twig renders everything; Stimulus adds small
 * behaviours (debounced search, character counter, delete confirm) and Turbo
 * swaps frames / streams partial HTML back. No SPA, no JSON API.
 */
class TaskController extends AbstractController
{
    public function __construct(
        private TaskRepository $tasks,
        private EntityManagerInterface $em,
    ) {}

    #[Route('/', name: 'task_index', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $query = $request->query->getString('q');
        $status = $this->status($request);
        $list = $this->tasks->search($query, $status);

        // Turbo Frame request (live search / filter): return only the frame.
        if ('task-list' === $request->headers->get('Turbo-Frame')) {
            return $this->render('task/_list.html.twig', ['tasks' => $list, 'q' => $query, 'status' => $status]);
        }

        return $this->render('task/index.html.twig', [
            'tasks' => $list,
            'counts' => $this->tasks->counts(),
            'form' => $this->createForm(TaskType::class, new Task())->createView(),
            'q' => $query,
            'status' => $status,
        ]);
    }

    #[Route('/tasks', name: 'task_create', methods: ['POST'])]
    public function create(Request $request): Response
    {
        $task = new Task();
        $form = $this->createForm(TaskType::class, $task);
        $form->handleRequest($request);

        if (!$form->isSubmitted() || !$form->isValid()) {
            // 422 + the form frame re-rendered with inline errors. Turbo keeps
            // the rest of the page untouched; without JS it is a full page.
            $status = $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK;
            if ($this->wantsTurbo($request)) {
                return $this->render('task/_form.html.twig', ['form' => $form->createView()], new Response(null, $status));
            }
            return $this->render('task/index.html.twig', $this->indexVars($form->createView()), new Response(null, $status));
        }

        $this->em->persist($task);
        $this->em->flush();

        if (TurboBundle::STREAM_FORMAT === $request->getPreferredFormat()) {
            $freshForm = $this->createForm(TaskType::class, new Task())->createView();
            $counts = $this->tasks->counts();
            return (new TurboStreamResponse())
                ->prepend('#task-items', $this->renderView('task/_row.html.twig', ['task' => $task]))
                ->replace('#counters', $this->renderView('task/_counters.html.twig', ['counts' => $counts]))
                ->update('#shown-count', $counts['total'].' shown')
                ->replace('#task-form', $this->renderView('task/_form.html.twig', ['form' => $freshForm]));
        }

        return $this->redirectToRoute('task_index');
    }

    #[Route('/tasks/{id}', name: 'task_row', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function row(Task $task): Response
    {
        return $this->render('task/_row.html.twig', ['task' => $task]);
    }

    #[Route('/tasks/{id}/toggle', name: 'task_toggle', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function toggle(Task $task, Request $request): Response
    {
        if (!$this->isCsrfTokenValid('toggle'.$task->getId(), (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
        $task->toggle();
        $this->em->flush();

        if (TurboBundle::STREAM_FORMAT === $request->getPreferredFormat()) {
            return (new TurboStreamResponse())
                ->replace('#task_'.$task->getId(), $this->renderView('task/_row.html.twig', ['task' => $task]))
                ->replace('#counters', $this->renderView('task/_counters.html.twig', ['counts' => $this->tasks->counts()]));
        }

        return $this->redirectToRoute('task_index');
    }

    #[Route('/tasks/{id}/edit', name: 'task_edit', methods: ['GET', 'POST'], requirements: ['id' => '\d+'])]
    public function edit(Task $task, Request $request): Response
    {
        $form = $this->createForm(TaskType::class, $task);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->em->flush();
            if (TurboBundle::STREAM_FORMAT === $request->getPreferredFormat()) {
                return (new TurboStreamResponse())
                    ->replace('#task_'.$task->getId(), $this->renderView('task/_row.html.twig', ['task' => $task]));
            }
            return $this->redirectToRoute('task_index');
        }

        $status = $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK;
        return $this->render('task/_edit.html.twig', ['task' => $task, 'form' => $form->createView()], new Response(null, $status));
    }

    #[Route('/tasks/{id}/delete', name: 'task_delete', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function delete(Task $task, Request $request): Response
    {
        if (!$this->isCsrfTokenValid('delete'.$task->getId(), (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
        $id = $task->getId();
        $this->em->remove($task);
        $this->em->flush();

        if (TurboBundle::STREAM_FORMAT === $request->getPreferredFormat()) {
            $counts = $this->tasks->counts();
            return (new TurboStreamResponse())
                ->remove('#task_'.$id)
                ->replace('#counters', $this->renderView('task/_counters.html.twig', ['counts' => $counts]))
                ->update('#shown-count', $counts['total'].' shown');
        }

        return $this->redirectToRoute('task_index');
    }

    private function status(Request $request): string
    {
        $status = $request->query->getString('status', 'all');
        return \in_array($status, ['all', 'open', 'done'], true) ? $status : 'all';
    }

    private function wantsTurbo(Request $request): bool
    {
        return $request->headers->has('Turbo-Frame')
            || TurboBundle::STREAM_FORMAT === $request->getPreferredFormat();
    }

    private function indexVars($formView): array
    {
        return [
            'tasks' => $this->tasks->search(null, 'all'),
            'counts' => $this->tasks->counts(),
            'form' => $formView,
            'q' => '',
            'status' => 'all',
        ];
    }
}
