<?php

namespace App\Entity;

use App\Enum\WorkStatus;
use App\Repository\TaskMaterialRepository;
use App\Util\Quantity;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Bir görevde harcanacak malzeme: hangi stok kartından ne kadar, hangi alt görev tüketecek.
 * Alt görev onaylanınca gerçek kullanılan miktar (usedQuantity) stoktan düşülür; yeniden açılınca iade edilir.
 * Stok miktarını yalnızca StockService değiştirir; bu sınıf yalnızca durumu tutar.
 */
#[ORM\Entity(repositoryClass: TaskMaterialRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_task_material_subtask_item', columns: ['sub_task_id', 'item_id'])]
class TaskMaterial
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'materials')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Task $task;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private StockItem $item;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private SubTask $subTask;

    #[ORM\Column(type: Types::DECIMAL, precision: 14, scale: 3)]
    private string $plannedQuantity;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $note = null;

    /** Düşülen miktar; null = henüz düşülmedi. 0 olabilir (hiç kullanılmadı). */
    #[ORM\Column(type: Types::DECIMAL, precision: 14, scale: 3, nullable: true)]
    private ?string $usedQuantity = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $consumedAt = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?User $consumedBy = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private User $createdBy;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    /** İyimser kilit: onay ile aynı anda yapılan düzenleme birbirinin üzerine yazamaz. */
    #[ORM\Column(type: Types::INTEGER)]
    #[ORM\Version]
    private int $version = 1;

    public function __construct(Task $task, StockItem $item, SubTask $subTask, string $plannedQuantity, User $createdBy, \DateTimeImmutable $createdAt)
    {
        $this->task = $task;
        $this->item = $item;
        $this->subTask = $subTask;
        $this->setPlannedQuantity($plannedQuantity);
        $this->createdBy = $createdBy;
        $this->createdAt = $createdAt;
        $task->addMaterial($this);
    }

    public function getId(): ?int { return $this->id; }
    public function getTask(): Task { return $this->task; }

    public function getItem(): StockItem { return $this->item; }
    public function setItem(StockItem $item): static { $this->item = $item; return $this; }

    public function getSubTask(): SubTask { return $this->subTask; }
    public function setSubTask(SubTask $subTask): static { $this->subTask = $subTask; return $this; }

    public function getPlannedQuantity(): string { return bcadd($this->plannedQuantity, '0', Quantity::SCALE); }
    public function setPlannedQuantity(string $quantity): static { $this->plannedQuantity = bcadd($quantity, '0', Quantity::SCALE); return $this; }

    public function getNote(): ?string { return $this->note; }
    public function setNote(?string $note): static { $this->note = null === $note || '' === trim($note) ? null : trim($note); return $this; }

    public function getUsedQuantity(): ?string { return null === $this->usedQuantity ? null : bcadd($this->usedQuantity, '0', Quantity::SCALE); }
    public function getConsumedAt(): ?\DateTimeImmutable { return $this->consumedAt; }
    public function getConsumedBy(): ?User { return $this->consumedBy; }
    public function getCreatedBy(): User { return $this->createdBy; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }

    public function isConsumed(): bool { return null !== $this->usedQuantity; }

    /** Tüketilmemiş ve alt görevi kapanmamış (Tamamlandı/İptal değil) malzeme değiştirilebilir. */
    public function isEditable(): bool
    {
        return !$this->isConsumed() && !in_array($this->subTask->getStatus(), [WorkStatus::Done, WorkStatus::Cancelled], true);
    }

    /** Bekliyor ve planlanan miktar şu anki stoktan fazla (uyarı; rezervasyon yok). */
    public function isShortOfStock(): bool
    {
        return !$this->isConsumed() && bccomp($this->getPlannedQuantity(), $this->item->getQuantity(), Quantity::SCALE) > 0;
    }

    public function markConsumed(string $used, User $by, \DateTimeImmutable $at): void
    {
        $this->usedQuantity = bcadd($used, '0', Quantity::SCALE);
        $this->consumedBy = $by;
        $this->consumedAt = $at;
    }

    public function markReturned(): void
    {
        $this->usedQuantity = null;
        $this->consumedBy = null;
        $this->consumedAt = null;
    }
}
