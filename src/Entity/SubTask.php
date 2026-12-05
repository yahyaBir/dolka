<?php

namespace App\Entity;

use App\Enum\Department;
use App\Enum\WorkStatus;
use App\Repository\SubTaskRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Tek bir kişiye atanan iş adımı (örn. "Nozul tornalama").
 * Statüsü yalnızca "subtask" workflow'u ile değişir (config/packages/workflow.yaml);
 * workflow, statüyü getMarking()/setMarking() üzerinden okur/yazar.
 */
#[ORM\Entity(repositoryClass: SubTaskRepository::class)]
#[ORM\Index(name: 'idx_subtask_assignee_status', columns: ['assignee_id', 'status'])]
class SubTask
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'subTasks')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Task $task;

    #[ORM\Column(length: 150)]
    #[Assert\NotBlank(message: 'Alt görev başlığı boş olamaz.')]
    #[Assert\Length(max: 150)]
    private string $title = '';

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?User $assignee = null;

    #[ORM\Column(length: 20, nullable: true, enumType: Department::class)]
    private ?Department $department = null;

    #[ORM\Column(length: 20)]
    private string $status = 'todo';

    #[ORM\Column(type: Types::DECIMAL, precision: 6, scale: 1, nullable: true)]
    #[Assert\PositiveOrZero(message: 'Tahmini süre negatif olamaz.')]
    #[Assert\LessThanOrEqual(9999, message: 'Tahmini süre en fazla 9999 saat olabilir.')]
    private ?string $estimatedHours = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $dueDate = null;

    #[ORM\Column]
    #[Assert\Range(notInRangeMessage: 'Sıra {{ min }} ile {{ max }} arasında olmalı.', min: 0, max: 10000)]
    private int $position = 0;

    /** İlk "Başla" anı; yeniden açılınca korunur. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $startedAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $completedAt = null;

    /** Beklemede / geri gönderme sebebi (son not). */
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $statusNote = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    /**
     * İyimser kilit: iki kişi aynı anda işlem yaparsa (çift dokunma, yönetici iptal ederken
     * çalışanın kontrole göndermesi) ikincisi reddedilir, statü geçmişi tutarlı kalır.
     */
    #[ORM\Column(type: Types::INTEGER)]
    #[ORM\Version]
    private int $version = 1;

    public function __construct(Task $task)
    {
        $this->task = $task;
        $this->position = $task->nextSubTaskPosition();
        $this->createdAt = new \DateTimeImmutable();
        $task->addSubTask($this);
    }

    public function getId(): ?int { return $this->id; }
    public function getTask(): Task { return $this->task; }
    public function getProject(): Project { return $this->task->getProject(); }

    public function getTitle(): string { return $this->title; }
    public function setTitle(string $title): static { $this->title = trim($title); return $this; }

    public function getDescription(): ?string { return $this->description; }
    public function setDescription(?string $description): static { $this->description = $description; return $this; }

    public function getAssignee(): ?User { return $this->assignee; }
    public function setAssignee(?User $assignee): static { $this->assignee = $assignee; return $this; }

    public function isAssignedTo(?User $user): bool
    {
        return null !== $user && null !== $this->assignee && $this->assignee->getId() === $user->getId();
    }

    public function getDepartment(): ?Department { return $this->department; }
    public function setDepartment(?Department $department): static { $this->department = $department; return $this; }

    public function getStatus(): WorkStatus { return WorkStatus::from($this->status); }

    /** @internal Workflow marking store için. Statüyü değiştirmek için SubTaskTransitioner kullanın. */
    public function getMarking(): string { return $this->status; }

    /** @internal Workflow marking store için. */
    public function setMarking(string $marking, array $context = []): void { $this->status = $marking; }

    public function getEstimatedHours(): ?float { return null === $this->estimatedHours ? null : (float) $this->estimatedHours; }
    public function setEstimatedHours(?float $hours): static { $this->estimatedHours = null === $hours ? null : (string) $hours; return $this; }

    public function getDueDate(): ?\DateTimeImmutable { return $this->dueDate; }
    public function setDueDate(?\DateTimeImmutable $dueDate): static { $this->dueDate = $dueDate; return $this; }

    public function getPosition(): int { return $this->position; }
    public function setPosition(int $position): static { $this->position = $position; return $this; }

    public function getStartedAt(): ?\DateTimeImmutable { return $this->startedAt; }
    public function markStarted(\DateTimeImmutable $at): void { $this->startedAt ??= $at; }

    public function getCompletedAt(): ?\DateTimeImmutable { return $this->completedAt; }
    public function markCompleted(?\DateTimeImmutable $at): void { $this->completedAt = $at; }

    public function getStatusNote(): ?string { return $this->statusNote; }
    public function setStatusNote(?string $note): void { $this->statusNote = $note; }

    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }

    public function isOverdue(?\DateTimeImmutable $today = null): bool
    {
        $today ??= new \DateTimeImmutable('today');

        return null !== $this->dueDate && $this->getStatus()->isOpen() && $this->dueDate < $today;
    }
}
