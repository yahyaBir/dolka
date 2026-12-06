<?php

namespace App\Entity;

use App\Util\Quantity;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Sayımda bir kart. Sistem miktarı sayılan değer girildiği anda alınır; onayda fark
 * (sayılan − o anki sistem miktarı) uygulanır, böylece sayımdan sonraki hareketler korunur.
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'uniq_count_item', columns: ['count_id', 'item_id'])]
class StockCountLine
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'lines')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private StockCount $count;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private StockItem $item;

    #[ORM\Column(type: Types::DECIMAL, precision: 14, scale: 3, nullable: true)]
    private ?string $countedQuantity = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 14, scale: 3, nullable: true)]
    private ?string $systemQuantity = null;

    #[ORM\ManyToOne]
    private ?User $countedBy = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $countedAt = null;

    public function __construct(StockCount $count, StockItem $item)
    {
        $this->count = $count;
        $this->item = $item;
        $count->addLine($this);
    }

    public function getId(): ?int { return $this->id; }
    public function getCount(): StockCount { return $this->count; }
    public function getItem(): StockItem { return $this->item; }
    public function isCounted(): bool { return null !== $this->countedQuantity; }
    public function getCountedBy(): ?User { return $this->countedBy; }
    public function getCountedAt(): ?\DateTimeImmutable { return $this->countedAt; }

    public function getCountedQuantity(): ?string
    {
        return null === $this->countedQuantity ? null : bcadd($this->countedQuantity, '0', Quantity::SCALE);
    }

    public function getSystemQuantity(): ?string
    {
        return null === $this->systemQuantity ? null : bcadd($this->systemQuantity, '0', Quantity::SCALE);
    }

    /** Sayılan − sistem; sayılmadıysa null. */
    public function getDifference(): ?string
    {
        return $this->isCounted() ? bcsub((string) $this->getCountedQuantity(), (string) $this->getSystemQuantity(), Quantity::SCALE) : null;
    }

    public function hasDifference(): bool
    {
        return $this->isCounted() && 0 !== bccomp((string) $this->getDifference(), '0', Quantity::SCALE);
    }

    /** null: sayımı geri al. */
    public function record(?string $counted, User $by, \DateTimeImmutable $at): void
    {
        if (null === $counted) {
            $this->countedQuantity = $this->systemQuantity = null;
            $this->countedBy = null;
            $this->countedAt = null;

            return;
        }
        $this->countedQuantity = $counted;
        $this->systemQuantity = $this->item->getQuantity();
        $this->countedBy = $by;
        $this->countedAt = $at;
    }
}
