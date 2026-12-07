<?php

namespace App\Entity;

use App\Repository\NotificationRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Uygulama içi bildirim (zil). Türler: yorumda anılma (comment dolu), iş atandı / kontrole geldi / onaylandı /
 * geri gönderildi (subTask dolu), stok kritik seviyeye düştü (stockItem dolu). Bağlı kayıt silinince bildirim de silinir.
 */
#[ORM\Entity(repositoryClass: NotificationRepository::class)]
#[ORM\Index(name: 'idx_notification_recipient_read', columns: ['recipient_id', 'read_at'])]
class Notification
{
    public const TYPE_MENTION = 'mention';
    public const TYPE_ASSIGNED = 'assigned';
    public const TYPE_REVIEW = 'review';
    public const TYPE_APPROVED = 'approved';
    public const TYPE_RETURNED = 'returned';
    public const TYPE_CRITICAL_STOCK = 'critical_stock';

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
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    private ?Comment $comment;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    private ?SubTask $subTask;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    private ?StockItem $stockItem;

    /** Geri gönderme notu gibi kısa açıklama. */
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $note;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $readAt = null;

    public function __construct(
        User $recipient,
        ?User $actor,
        string $type,
        ?Comment $comment,
        \DateTimeImmutable $at,
        ?SubTask $subTask = null,
        ?StockItem $stockItem = null,
        ?string $note = null,
    ) {
        $this->recipient = $recipient;
        $this->actor = $actor;
        $this->type = $type;
        $this->comment = $comment;
        $this->subTask = $subTask;
        $this->stockItem = $stockItem;
        $this->note = null === $note || '' === trim($note) ? null : mb_substr(trim($note), 0, 255);
        $this->createdAt = $at;
    }

    public function getId(): ?int { return $this->id; }
    public function getRecipient(): User { return $this->recipient; }
    public function getActor(): ?User { return $this->actor; }
    public function getType(): string { return $this->type; }
    public function getComment(): ?Comment { return $this->comment; }
    public function getSubTask(): ?SubTask { return $this->subTask; }
    public function getStockItem(): ?StockItem { return $this->stockItem; }
    public function getNote(): ?string { return $this->note; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function getReadAt(): ?\DateTimeImmutable { return $this->readAt; }

    public function isRead(): bool { return null !== $this->readAt; }

    public function markRead(\DateTimeImmutable $at): void
    {
        $this->readAt ??= $at;
    }
}
