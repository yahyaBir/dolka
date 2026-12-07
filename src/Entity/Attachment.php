<?php

namespace App\Entity;

use App\Repository\AttachmentRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Görev ya da alt göreve yüklenen dosya (çizim, malzeme listesi, fotoğraf…).
 * Dosyanın kendisi public/ dışında saklanır (AttachmentStorage); burada yalnızca bilgisi tutulur.
 */
#[ORM\Entity(repositoryClass: AttachmentRepository::class)]
#[ORM\Index(name: 'idx_attachment_task', columns: ['task_id', 'created_at'])]
class Attachment
{
    private const INLINE_TYPES = ['application/pdf', 'image/jpeg', 'image/png'];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Task $task;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    private ?SubTask $subTask;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?User $uploadedBy;

    #[ORM\Column(length: 255)]
    private string $originalName;

    #[ORM\Column(length: 120, unique: true)]
    private string $storedPath;

    #[ORM\Column(length: 120)]
    private string $mimeType;

    #[ORM\Column]
    private int $size;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(Task $task, ?SubTask $subTask, User $uploadedBy, string $originalName, string $storedPath, string $mimeType, int $size, \DateTimeImmutable $at)
    {
        $this->task = $task;
        $this->subTask = $subTask;
        $this->uploadedBy = $uploadedBy;
        $this->originalName = mb_substr($originalName, 0, 255);
        $this->storedPath = $storedPath;
        $this->mimeType = $mimeType;
        $this->size = $size;
        $this->createdAt = $at;
    }

    public function getId(): ?int { return $this->id; }
    public function getTask(): Task { return $this->task; }
    public function getSubTask(): ?SubTask { return $this->subTask; }
    public function getUploadedBy(): ?User { return $this->uploadedBy; }
    public function getOriginalName(): string { return $this->originalName; }
    public function getStoredPath(): string { return $this->storedPath; }
    public function getMimeType(): string { return $this->mimeType; }
    public function getSize(): int { return $this->size; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }

    public function getExtension(): string { return strtolower(pathinfo($this->originalName, PATHINFO_EXTENSION)); }

    /** PDF ve resimler tarayıcıda açılır; diğerleri indirilir. */
    public function isInline(): bool { return in_array($this->mimeType, self::INLINE_TYPES, true); }

    public function isOwnedBy(User $user): bool
    {
        return null !== $this->uploadedBy && $this->uploadedBy === $user;
    }
}
