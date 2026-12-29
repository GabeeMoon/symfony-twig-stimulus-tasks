<?php
namespace App\Tests\Functional;

use App\Entity\Task;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class TaskBoardTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $tool = new SchemaTool($this->em);
        $metadata = $this->em->getMetadataFactory()->getAllMetadata();
        $tool->dropSchema($metadata);
        $tool->createSchema($metadata);
        foreach ([
            ['Review pull request: API pagination', 'Backend', 'high', false],
            ['Write tests for invoice export', 'Backend', 'normal', false],
            ['Update Docker image to PHP 8.4', 'DevOps', 'low', true],
        ] as [$title, $project, $priority, $done]) {
            $this->em->persist((new Task())->setTitle($title)->setProject($project)->setPriority($priority)->setDone($done));
        }
        $this->em->flush();
        $this->em->clear();
    }

    public function testIndexRendersTasksAndCounters(): void
    {
        $crawler = $this->client->request('GET', '/');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Task Board');
        self::assertCount(3, $crawler->filter('#task-items article'));
        self::assertSelectorTextContains('[data-counter="total"]', '3');
        self::assertSelectorTextContains('[data-counter="open"]', '2');
        self::assertSelectorTextContains('[data-counter="done"]', '1');
        // Stimulus controllers are wired in the server-rendered HTML.
        self::assertSelectorExists('[data-controller="search"]');
        self::assertSelectorExists('[data-controller="char-counter"]');
    }

    public function testLiveSearchReturnsOnlyTheFrameWithMatches(): void
    {
        $crawler = $this->client->request('GET', '/?q=invoice', [], [], ['HTTP_TURBO_FRAME' => 'task-list']);
        self::assertResponseIsSuccessful();
        $html = $this->client->getResponse()->getContent();
        self::assertStringContainsString('<turbo-frame id="task-list">', $html);
        self::assertStringNotContainsString('<html', $html);
        self::assertCount(1, $crawler->filter('article'));
        self::assertSelectorTextContains('article h2', 'Write tests for invoice export');
    }

    public function testStatusFilterShowsOnlyDone(): void
    {
        $crawler = $this->client->request('GET', '/?status=done', [], [], ['HTTP_TURBO_FRAME' => 'task-list']);
        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('article'));
        self::assertSelectorTextContains('article h2', 'Update Docker image to PHP 8.4');
    }

    public function testCreateValidTaskRedirectsWithoutTurbo(): void
    {
        $crawler = $this->client->request('GET', '/');
        $form = $crawler->selectButton('Add task')->form([
            'task[title]' => 'Ship Twig and Stimulus demo',
            'task[project]' => 'Frontend',
            'task[priority]' => 'high',
        ]);
        $this->client->submit($form);
        self::assertResponseRedirects('/');
        self::assertSame(4, $this->taskCount());
    }

    public function testCreateValidTaskStreamsRowCountersAndFreshForm(): void
    {
        $token = $this->formToken('/');
        $this->client->request('POST', '/tasks', [
            'task' => ['title' => 'Ship Twig and Stimulus demo', 'project' => 'Frontend', 'priority' => 'high', '_token' => $token],
        ], [], ['HTTP_ACCEPT' => 'text/vnd.turbo-stream.html']);
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'text/vnd.turbo-stream.html; charset=UTF-8');
        $html = $this->client->getResponse()->getContent();
        self::assertStringContainsString('<turbo-stream action="prepend" targets="#task-items">', $html);
        self::assertStringContainsString('Ship Twig and Stimulus demo', $html);
        self::assertStringContainsString('<turbo-stream action="replace" targets="#counters">', $html);
        self::assertStringContainsString('data-counter="total">4<', $html);
        self::assertStringContainsString('data-counter="open">3<', $html);
        self::assertStringContainsString('targets="#shown-count"', $html);
        self::assertSame(4, $this->taskCount());
    }

    public function testCreateInvalidTaskReturns422WithInlineError(): void
    {
        $token = $this->formToken('/');
        $this->client->request('POST', '/tasks', [
            'task' => ['title' => 'ab', 'project' => 'Frontend', 'priority' => 'normal', '_token' => $token],
        ], [], ['HTTP_ACCEPT' => 'text/vnd.turbo-stream.html', 'HTTP_TURBO_FRAME' => 'task-form']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.msg-err', 'Title needs at least 3 characters.');
        self::assertSelectorExists('input.bad');
        self::assertSame(3, $this->taskCount());
    }

    public function testToggleFlipsDoneAndStreamsUpdatedCounters(): void
    {
        $task = $this->em->getRepository(Task::class)->findOneBy(['title' => 'Write tests for invoice export']);
        $crawler = $this->client->request('GET', '/');
        $token = $crawler->filter('#task_'.$task->getId().' .toggle-form input[name="_token"]')->attr('value');
        $this->client->request('POST', '/tasks/'.$task->getId().'/toggle', ['_token' => $token], [], ['HTTP_ACCEPT' => 'text/vnd.turbo-stream.html']);
        self::assertResponseIsSuccessful();
        $html = $this->client->getResponse()->getContent();
        self::assertStringContainsString('action="replace" targets="#task_'.$task->getId().'"', $html);
        self::assertStringContainsString('data-counter="open">1<', $html);
        self::assertStringContainsString('data-counter="done">2<', $html);
        $this->em->clear();
        self::assertTrue($this->em->find(Task::class, $task->getId())->isDone());
    }

    public function testToggleRejectsBadCsrfToken(): void
    {
        $task = $this->em->getRepository(Task::class)->findOneBy(['done' => false]);
        $this->client->request('POST', '/tasks/'.$task->getId().'/toggle', ['_token' => 'forged']);
        self::assertResponseStatusCodeSame(403);
    }

    public function testInlineEditUpdatesTitleAndValidates(): void
    {
        $task = $this->em->getRepository(Task::class)->findOneBy(['title' => 'Review pull request: API pagination']);
        $crawler = $this->client->request('GET', '/tasks/'.$task->getId().'/edit', [], [], ['HTTP_TURBO_FRAME' => 'task_'.$task->getId()]);
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('<turbo-frame id="task_'.$task->getId().'">', $this->client->getResponse()->getContent());
        $token = $crawler->filter('input[name="task[_token]"]')->attr('value');

        // Invalid edit: 422, error inline, title unchanged.
        $this->client->request('POST', '/tasks/'.$task->getId().'/edit', [
            'task' => ['title' => 'x', 'project' => 'Backend', 'priority' => 'high', '_token' => $token],
        ], [], ['HTTP_ACCEPT' => 'text/vnd.turbo-stream.html']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.msg-err', 'Title needs at least 3 characters.');

        // Valid edit: streamed row replacement with the new title.
        $this->client->request('POST', '/tasks/'.$task->getId().'/edit', [
            'task' => ['title' => 'Review pull request: cursor pagination', 'project' => 'Backend', 'priority' => 'high', '_token' => $token],
        ], [], ['HTTP_ACCEPT' => 'text/vnd.turbo-stream.html']);
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Review pull request: cursor pagination', $this->client->getResponse()->getContent());
        $this->em->clear();
        self::assertSame('Review pull request: cursor pagination', $this->em->find(Task::class, $task->getId())->getTitle());
    }

    public function testDeleteRemovesTaskAndStreamsCounters(): void
    {
        $task = $this->em->getRepository(Task::class)->findOneBy(['done' => true]);
        $crawler = $this->client->request('GET', '/');
        $token = $crawler->filter('#task_'.$task->getId().' form[data-controller="confirm"] input[name="_token"]')->attr('value');
        $this->client->request('POST', '/tasks/'.$task->getId().'/delete', ['_token' => $token], [], ['HTTP_ACCEPT' => 'text/vnd.turbo-stream.html']);
        self::assertResponseIsSuccessful();
        $html = $this->client->getResponse()->getContent();
        self::assertStringContainsString('<turbo-stream action="remove" targets="#task_'.$task->getId().'">', $html);
        self::assertStringContainsString('data-counter="total">2<', $html);
        self::assertSame(2, $this->taskCount());
    }

    private function formToken(string $url): string
    {
        $crawler = $this->client->request('GET', $url);
        return $crawler->filter('#task-form input[name="task[_token]"]')->attr('value');
    }

    private function taskCount(): int
    {
        $this->em->clear();
        return (int) $this->em->getRepository(Task::class)->count([]);
    }
}
