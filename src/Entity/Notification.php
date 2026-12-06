<?php

namespace App\Entity;

use App\Repository\NotificationRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Uygulama içi bildirim (zil). Şimdilik yalnızca yorumda anılma; type ileride başka türler için.
 * Yorum silinince bildirimi de silinir.
 */
#[ORM\Entity(repositoryClass: NotificationRepository::class)]
#[ORM\Index(name: 'idx_notification_recipient_read', columns: ['recipient_id', 'read_at'])]
class Notification
{
    public const TYPE_MENTION = 'mention';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $recipient;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?User $actor;

    #[ORM\Column(length: 20)]
    private string $type;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Comment $comment;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $readAt = null;

    public function __construct(User $recipient, ?User $actor, string $type, Comment $comment, \DateTimeImmutable $at)
    {
        $this->recipient = $recipient;
        $this->actor = $actor;
        $this->type = $type;
        $this->comment = $comment;
        $this->createdAt = $at;
    }

    public function getId(): ?int { return $this->id; }
    public function getRecipient(): User { return $this->recipient; }
    public function getActor(): ?User { return $this->actor; }
    public function getType(): string { return $this->type; }
    public function getComment(): Comment { return $this->comment; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function getReadAt(): ?\DateTimeImmutable { return $this->readAt; }

    public function isRead(): bool { return null !== $this->readAt; }

    public function markRead(\DateTimeImmutable $at): void
    {
        $this->readAt ??= $at;
    }
}
