<?php

namespace App\Entity;

use App\Repository\ActivityLogRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Etkinlik geçmişi satırı: kim, ne zaman, hangi projede ne yaptı. Cümle kayıt anında hazırlanır (summary);
 * görev/alt görev silinse de okunur kalır. Kayıtları App\Doctrine\ActivityRecorder üretir.
 */
#[ORM\Entity(repositoryClass: ActivityLogRepository::class, readOnly: true)]
#[ORM\Index(name: 'idx_activity_project', columns: ['project_id', 'created_at'])]
#[ORM\Index(name: 'idx_activity_task', columns: ['task_id', 'created_at'])]
#[ORM\Index(name: 'idx_activity_created', columns: ['created_at'])]
class ActivityLog
{
    public const PROJECT_CREATED = 'project.created';
    public const PROJECT_UPDATED = 'project.updated';
    public const PROJECT_STATUS = 'project.status';
    public const TASK_CREATED = 'task.created';
    public const TASK_UPDATED = 'task.updated';
    public const SUBTASK_CREATED = 'subtask.created';
    public const SUBTASK_UPDATED = 'subtask.updated';
    public const SUBTASK_ASSIGNED = 'subtask.assigned';
    public const SUBTASK_STATUS = 'subtask.status';
    public const COMMENT_ADDED = 'comment.added';
    public const ATTACHMENT_ADDED = 'attachment.added';
    public const ATTACHMENT_REMOVED = 'attachment.removed';
    public const MATERIAL_ADDED = 'material.added';
    public const MATERIAL_REMOVED = 'material.removed';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?User $actor;

    #[ORM\Column(length: 30)]
    private string $type;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Project $project;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?Task $task;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?SubTask $subTask;

    #[ORM\Column(length: 255)]
    private string $summary;

    #[ORM\Column(length: 500, nullable: true)]
    private ?string $detail;

    public function __construct(
        string $type,
        Project $project,
        ?Task $task,
        ?SubTask $subTask,
        ?User $actor,
        string $summary,
        ?string $detail,
        \DateTimeImmutable $at,
    ) {
        $this->type = $type;
        $this->project = $project;
        $this->task = $task;
        $this->subTask = $subTask;
        $this->actor = $actor;
        $this->summary = mb_substr($summary, 0, 255);
        $this->detail = null === $detail || '' === trim($detail) ? null : mb_substr(trim($detail), 0, 500);
        $this->createdAt = $at;
    }

    public function getId(): ?int { return $this->id; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function getActor(): ?User { return $this->actor; }
    public function getType(): string { return $this->type; }
    public function getProject(): Project { return $this->project; }
    public function getTask(): ?Task { return $this->task; }
    public function getSubTask(): ?SubTask { return $this->subTask; }
    public function getSummary(): string { return $this->summary; }
    public function getDetail(): ?string { return $this->detail; }

    /** Simge/renk için kaba grup: create, update, status, comment, file, material. */
    public function getKind(): string
    {
        return match (true) {
            str_ends_with($this->type, '.created') => 'create',
            str_ends_with($this->type, '.status') => 'status',
            str_starts_with($this->type, 'comment.') => 'comment',
            str_starts_with($this->type, 'attachment.') => 'file',
            str_starts_with($this->type, 'material.') => 'material',
            default => 'update',
        };
    }
}
