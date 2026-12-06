<?php

namespace App\Entity;

use App\Repository\CommentRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Görev ya da alt görev altındaki yorum. subTask boşsa göreve, doluysa o alt göreve aittir.
 * Gövde düz metindir; `@kullaniciadi` anmaları CommentService tarafından bildirime çevrilir.
 */
#[ORM\Entity(repositoryClass: CommentRepository::class)]
#[ORM\Index(name: 'idx_comment_task', columns: ['task_id', 'created_at'])]
class Comment
{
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
    private ?User $author;

    #[ORM\Column(type: Types::TEXT)]
    private string $body;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $editedAt = null;

    public function __construct(Task $task, ?SubTask $subTask, User $author, string $body, \DateTimeImmutable $at)
    {
        $this->task = $task;
        $this->subTask = $subTask;
        $this->author = $author;
        $this->body = trim($body);
        $this->createdAt = $at;
    }

    public function getId(): ?int { return $this->id; }
    public function getTask(): Task { return $this->task; }
    public function getSubTask(): ?SubTask { return $this->subTask; }
    public function getAuthor(): ?User { return $this->author; }
    public function getBody(): string { return $this->body; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function getEditedAt(): ?\DateTimeImmutable { return $this->editedAt; }

    public function edit(string $body, \DateTimeImmutable $at): void
    {
        $this->body = trim($body);
        $this->editedAt = $at;
    }

    public function isOwnedBy(User $user): bool
    {
        return null !== $this->author && $this->author === $user;
    }
}
