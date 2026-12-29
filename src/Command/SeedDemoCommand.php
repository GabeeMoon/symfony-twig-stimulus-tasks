<?php
namespace App\Command;

use App\Entity\Task;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:seed-demo', description: 'Reset the board to the demo tasks')]
class SeedDemoCommand extends Command
{
    public function __construct(private EntityManagerInterface $em) { parent::__construct(); }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->em->createQuery('DELETE FROM App\Entity\Task t')->execute();
        $rows = [
            ['Review pull request: API pagination', 'Backend', 'high', false],
            ['Write tests for invoice export', 'Backend', 'normal', false],
            ['Fix N+1 query on orders list', 'Performance', 'high', false],
            ['Add rate limit to login endpoint', 'Security', 'high', false],
            ['Update Docker image to PHP 8.4', 'DevOps', 'low', true],
            ['Document refresh token flow', 'Docs', 'normal', true],
        ];
        foreach ($rows as [$title, $project, $priority, $done]) {
            $task = (new Task())->setTitle($title)->setProject($project)->setPriority($priority)->setDone($done);
            $this->em->persist($task);
        }
        $this->em->flush();
        $output->writeln('Seeded '.count($rows).' demo tasks (4 open, 2 done).');
        return Command::SUCCESS;
    }
}
