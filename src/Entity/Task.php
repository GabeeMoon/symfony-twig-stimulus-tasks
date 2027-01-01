<?php
namespace App\Entity;

use App\Repository\TaskRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: TaskRepository::class)]
#[ORM\Table(name: 'task')]
class Task
{
    public const PRIORITIES = ['low', 'normal', 'high'];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 80)]
    #[Assert\NotBlank(message: 'Give the task a title.')]
    #[Assert\Length(min: 3, max: 80, minMessage: 'Title needs at least {{ limit }} characters.', maxMessage: 'Title can have at most {{ limit }} characters.')]
    private string $title = '';

    #[ORM\Column(length: 40)]
    #[Assert\NotBlank(message: 'Which project is this for?')]
    #[Assert\Length(max: 40, maxMessage: 'Project can have at most {{ limit }} characters.')]
    private string $project = '';

    #[ORM\Column(length: 10)]
    #[Assert\Choice(choices: self::PRIORITIES, message: 'Pick low, normal or high priority.')]
    private string $priority = 'normal';

    #[ORM\Column]
    private bool $done = false;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $completedAt = null;

    public function __construct() { $this->createdAt = new \DateTimeImmutable(); }

    public function getId(): ?int { return $this->id; }
    public function getTitle(): string { return $this->title; }
    public function setTitle(string $title): static { $this->title = trim($title); return $this; }
    public function getProject(): string { return $this->project; }
    public function setProject(string $project): static { $this->project = trim($project); return $this; }
    public function getPriority(): string { return $this->priority; }
    public function setPriority(string $priority): static { $this->priority = $priority; return $this; }
    public function isDone(): bool { return $this->done; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function getCompletedAt(): ?\DateTimeImmutable { return $this->completedAt; }

    public function toggle(): void
    {
        $this->setDone(!$this->done);
    }

    public function setDone(bool $done): static
    {
        if ($done === $this->done) {
            // Idempotent: re-applying the current state (seed, import, retry)
            // must not move completedAt, which records the first completion.
            return $this;
        }
        $this->done = $done;
        $this->completedAt = $done ? new \DateTimeImmutable() : null;
        return $this;
    }
}
