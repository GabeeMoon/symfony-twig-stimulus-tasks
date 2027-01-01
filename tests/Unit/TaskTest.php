<?php
namespace App\Tests\Unit;

use App\Entity\Task;
use PHPUnit\Framework\TestCase;

class TaskTest extends TestCase
{
    public function testCompletingSetsCompletedAtAndReopeningClearsIt(): void
    {
        $task = new Task();
        self::assertFalse($task->isDone());
        self::assertNull($task->getCompletedAt());

        $task->setDone(true);
        self::assertTrue($task->isDone());
        self::assertNotNull($task->getCompletedAt());

        $task->setDone(false);
        self::assertFalse($task->isDone());
        self::assertNull($task->getCompletedAt());
    }

    public function testCompletingAnAlreadyDoneTaskKeepsOriginalCompletedAt(): void
    {
        // Re-applying the done state (seed, import, retry) must not move the
        // completion timestamp: it records when the task was first finished.
        $task = new Task();
        $task->setDone(true);
        $original = new \DateTimeImmutable('2026-12-01 10:00:00');
        (new \ReflectionProperty(Task::class, 'completedAt'))->setValue($task, $original);

        $task->setDone(true);

        self::assertTrue($task->isDone());
        self::assertSame($original, $task->getCompletedAt());
    }

    public function testReopeningAnOpenTaskStaysOpenWithoutCompletedAt(): void
    {
        $task = new Task();
        $task->setDone(false);

        self::assertFalse($task->isDone());
        self::assertNull($task->getCompletedAt());
    }

    public function testToggleFlipsStateAndCompletedAtTogether(): void
    {
        $task = new Task();

        $task->toggle();
        self::assertTrue($task->isDone());
        self::assertNotNull($task->getCompletedAt());

        $task->toggle();
        self::assertFalse($task->isDone());
        self::assertNull($task->getCompletedAt());
    }
}
