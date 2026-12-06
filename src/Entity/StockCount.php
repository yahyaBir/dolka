<?php

namespace App\Entity;

use App\Enum\CountStatus;
use App\Repository\StockCountRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

/**
 * Stok sayımı: açılınca kapsamdaki aktif kartlar satır olur, sayılan miktarlar girilir,
 * onaylanınca farklar "Sayım farkı" hareketi olarak stoğa işlenir (StockCountService).
 */
#[ORM\Entity(repositoryClass: StockCountRepository::class)]
class StockCount
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** Boşsa tüm depo. */
    #[ORM\ManyToOne]
    private ?Category $category = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $note = null;

    #[ORM\Column(length: 12, enumType: CountStatus::class)]
    private CountStatus $status = CountStatus::Open;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private User $createdBy;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\ManyToOne]
    private ?User $closedBy = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $closedAt = null;

    /** @var Collection<int, StockCountLine> */
    #[ORM\OneToMany(targetEntity: StockCountLine::class, mappedBy: 'count', cascade: ['persist', 'refresh'], orphanRemoval: true)]
    #[ORM\OrderBy(['id' => 'ASC'])]
    private Collection $lines;

    public function __construct(User $createdBy, \DateTimeImmutable $createdAt, ?Category $category = null, ?string $note = null)
    {
        $this->createdBy = $createdBy;
        $this->createdAt = $createdAt;
        $this->category = $category;
        $this->note = null === $note || '' === trim($note) ? null : mb_substr(trim($note), 0, 255);
        $this->lines = new ArrayCollection();
    }

    public function getId(): ?int { return $this->id; }
    public function getCategory(): ?Category { return $this->category; }
    public function getNote(): ?string { return $this->note; }
    public function getStatus(): CountStatus { return $this->status; }
    public function isOpen(): bool { return CountStatus::Open === $this->status; }
    public function getCreatedBy(): User { return $this->createdBy; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function getClosedBy(): ?User { return $this->closedBy; }
    public function getClosedAt(): ?\DateTimeImmutable { return $this->closedAt; }

    /** @return Collection<int, StockCountLine> */
    public function getLines(): Collection { return $this->lines; }

    public function addLine(StockCountLine $line): void { $this->lines->add($line); }

    public function countedLines(): int
    {
        return $this->lines->filter(static fn (StockCountLine $l) => $l->isCounted())->count();
    }

    public function differenceLines(): int
    {
        return $this->lines->filter(static fn (StockCountLine $l) => $l->hasDifference())->count();
    }

    /** @internal StockCountService */
    public function close(CountStatus $status, User $by, \DateTimeImmutable $at): void
    {
        if (!$this->isOpen()) {
            throw new \LogicException('Sayım zaten kapalı.');
        }
        $this->status = $status;
        $this->closedBy = $by;
        $this->closedAt = $at;
    }
}
