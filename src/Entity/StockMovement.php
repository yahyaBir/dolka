<?php

namespace App\Entity;

use App\Enum\MovementType;
use App\Repository\StockMovementRepository;
use App\Util\Quantity;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Stok miktarındaki her değişimin kaydı (değiştirilemez). change işaretlidir: giriş +, çıkış −.
 * before/after o anki miktarları tutar; geçmiş tek başına okunabilir.
 */
#[ORM\Entity(repositoryClass: StockMovementRepository::class, readOnly: true)]
#[ORM\Index(name: 'idx_stock_movement_item', columns: ['item_id', 'created_at'])]
#[ORM\Index(name: 'idx_stock_movement_subtask', columns: ['sub_task_id'])]
class StockMovement
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private StockItem $item,
        #[ORM\Column(length: 15, enumType: MovementType::class)]
        private MovementType $type,
        #[ORM\Column(type: Types::DECIMAL, precision: 14, scale: 3)]
        private string $change,
        #[ORM\Column(type: Types::DECIMAL, precision: 14, scale: 3)]
        private string $quantityBefore,
        #[ORM\Column(type: Types::DECIMAL, precision: 14, scale: 3)]
        private string $quantityAfter,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(onDelete: 'SET NULL')]
        private ?User $user,
        #[ORM\Column(length: 255, nullable: true)]
        private ?string $note,
        #[ORM\Column]
        private \DateTimeImmutable $createdAt,
        /** İşte kullanım / iade hareketinde ilgili alt görev. */
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(onDelete: 'SET NULL')]
        private ?SubTask $subTask = null,
    ) {
    }

    public function getId(): ?int { return $this->id; }
    public function getItem(): StockItem { return $this->item; }
    public function getType(): MovementType { return $this->type; }
    public function getChange(): string { return bcadd($this->change, '0', Quantity::SCALE); }
    public function getQuantityBefore(): string { return bcadd($this->quantityBefore, '0', Quantity::SCALE); }
    public function getQuantityAfter(): string { return bcadd($this->quantityAfter, '0', Quantity::SCALE); }
    public function getUser(): ?User { return $this->user; }
    public function getNote(): ?string { return $this->note; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function getSubTask(): ?SubTask { return $this->subTask; }
}
