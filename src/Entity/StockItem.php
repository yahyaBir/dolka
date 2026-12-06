<?php

namespace App\Entity;

use App\Enum\AttributeType;
use App\Enum\Currency;
use App\Enum\Unit;
use App\Repository\StockItemRepository;
use App\Util\Quantity;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Stok kartı. Kod kategoriye göre otomatik verilir (SAC-0001) ve değişmez; kategori de sonradan değişmez.
 * Miktar YALNIZCA StockService üzerinden, bir StockMovement ile değişir (denetlenebilir geçmiş).
 * Teknik özellik değerleri kategori alanlarının id'si ile JSON'da tutulur.
 */
#[ORM\Entity(repositoryClass: StockItemRepository::class)]
#[ORM\Index(name: 'idx_stock_item_category', columns: ['category_id', 'active'])]
class StockItem
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 20, unique: true)]
    private string $code = '';

    #[ORM\Column(length: 150)]
    #[Assert\NotBlank(message: 'Malzeme adı boş olamaz.')]
    #[Assert\Length(max: 150)]
    private string $name = '';

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Category $category;

    #[ORM\Column(length: 10, enumType: Unit::class)]
    private Unit $unit;

    /** Mevcut miktar. Yalnızca StockService değiştirir. */
    #[ORM\Column(type: Types::DECIMAL, precision: 14, scale: 3)]
    private string $quantity = '0.000';

    /** Bu miktarın altına inince (veya eşit olunca) kritik stok uyarısı. */
    #[ORM\Column(type: Types::DECIMAL, precision: 14, scale: 3, nullable: true)]
    private ?string $criticalLevel = null;

    #[ORM\ManyToOne]
    private ?Brand $brand = null;

    #[ORM\ManyToOne]
    private ?Supplier $supplier = null;

    /** Üreticinin parça numarası (örn. Festo DSBC-32-100-PPVA-N3). */
    #[ORM\Column(length: 80, nullable: true)]
    #[Assert\Length(max: 80)]
    private ?string $partNumber = null;

    /** Depodaki yeri: raf / göz. */
    #[ORM\Column(length: 40, nullable: true)]
    #[Assert\Length(max: 40)]
    private ?string $location = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description = null;

    /** @var array<string, string> kategori alanı id'si => değer (sayılar "2.500" biçiminde) */
    #[ORM\Column(type: Types::JSON)]
    private array $attributeValues = [];

    /** Son alış birim fiyatı. Yalnızca depo sorumlusu ve yönetici görür. */
    #[ORM\Column(type: Types::DECIMAL, precision: 12, scale: 2, nullable: true)]
    private ?string $unitPrice = null;

    #[ORM\Column(length: 3, enumType: Currency::class)]
    private Currency $currency = Currency::Try;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $priceUpdatedAt = null;

    #[ORM\Column]
    private bool $active = true;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private User $createdBy;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Version]
    #[ORM\Column(type: Types::INTEGER)]
    private int $version = 1;

    public function __construct(Category $category, User $createdBy)
    {
        $this->category = $category;
        $this->unit = $category->getDefaultUnit();
        $this->createdBy = $createdBy;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }

    public function getCode(): string { return $this->code; }

    public function assignCode(string $code): void
    {
        if ('' !== $this->code) {
            throw new \LogicException('Stok kodu zaten atanmış.');
        }
        $this->code = $code;
    }

    public function getName(): string { return $this->name; }
    public function setName(string $name): static { $this->name = trim($name); return $this; }

    public function getCategory(): Category { return $this->category; }

    public function getUnit(): Unit { return $this->unit; }
    public function setUnit(Unit $unit): static { $this->unit = $unit; return $this; }

    public function getQuantity(): string { return bcadd($this->quantity, '0', Quantity::SCALE); }

    /** @internal Yalnızca StockService. */
    public function applyQuantity(string $quantity): void { $this->quantity = bcadd($quantity, '0', Quantity::SCALE); }

    public function getCriticalLevel(): ?string { return null === $this->criticalLevel ? null : bcadd($this->criticalLevel, '0', Quantity::SCALE); }
    public function setCriticalLevel(?string $level): static
    {
        $this->criticalLevel = null === $level || '' === $level ? null : bcadd($level, '0', Quantity::SCALE);

        return $this;
    }

    public function isCritical(): bool
    {
        return null !== $this->criticalLevel && bccomp($this->getQuantity(), (string) $this->criticalLevel, Quantity::SCALE) <= 0;
    }

    public function isOutOfStock(): bool
    {
        return bccomp($this->getQuantity(), '0', Quantity::SCALE) <= 0;
    }

    public function getBrand(): ?Brand { return $this->brand; }
    public function setBrand(?Brand $brand): static { $this->brand = $brand; return $this; }

    public function getSupplier(): ?Supplier { return $this->supplier; }
    public function setSupplier(?Supplier $supplier): static { $this->supplier = $supplier; return $this; }

    public function getPartNumber(): ?string { return $this->partNumber; }
    public function setPartNumber(?string $v): static { $this->partNumber = null === $v || '' === trim($v) ? null : trim($v); return $this; }

    public function getLocation(): ?string { return $this->location; }
    public function setLocation(?string $v): static { $this->location = null === $v || '' === trim($v) ? null : trim($v); return $this; }

    public function getDescription(): ?string { return $this->description; }
    public function setDescription(?string $v): static { $this->description = null === $v || '' === trim($v) ? null : $v; return $this; }

    /** @return array<string, string> */
    public function getAttributeValues(): array { return $this->attributeValues; }

    public function getAttributeValue(CategoryAttribute $attribute): ?string
    {
        return $this->attributeValues[(string) $attribute->getId()] ?? null;
    }

    /** Boş değer alanı siler. Sayılar "2.500" biçiminde saklanır (Quantity::parse). */
    public function setAttributeValue(CategoryAttribute $attribute, string|int|float|null $value): static
    {
        $key = (string) $attribute->getId();
        $value = match ($attribute->getType()) {
            AttributeType::Number => Quantity::parse($value),
            default => null === $value ? null : trim((string) $value),
        };

        if (null === $value || '' === $value) {
            unset($this->attributeValues[$key]);
        } else {
            $this->attributeValues[$key] = $value;
        }

        return $this;
    }

    /** Kategoriden kaldırılan alanın değerini siler. */
    public function forgetAttributeValue(int $attributeId): void
    {
        unset($this->attributeValues[(string) $attributeId]);
    }

    /**
     * Kategorinin alanlarına göre gösterim: [['attribute' => CategoryAttribute, 'value' => '2 mm'], …].
     *
     * @return list<array{attribute: CategoryAttribute, value: string}>
     */
    public function getFormattedAttributes(): array
    {
        $rows = [];
        foreach ($this->category->getAttributes() as $attribute) {
            $rows[] = ['attribute' => $attribute, 'value' => $attribute->format($this->getAttributeValue($attribute))];
        }

        return $rows;
    }

    public function getUnitPrice(): ?string { return null === $this->unitPrice ? null : bcadd($this->unitPrice, '0', 2); }
    public function getCurrency(): Currency { return $this->currency; }
    public function getPriceUpdatedAt(): ?\DateTimeImmutable { return $this->priceUpdatedAt; }

    /** Fiyat değiştiyse güncelleme zamanı da değişir. */
    public function setPrice(?string $unitPrice, Currency $currency, \DateTimeImmutable $now): static
    {
        $unitPrice = null === $unitPrice || '' === $unitPrice ? null : bcadd($unitPrice, '0', 2);
        if ($unitPrice !== $this->getUnitPrice() || $currency !== $this->currency) {
            $this->priceUpdatedAt = null === $unitPrice ? null : $now;
        }
        $this->unitPrice = $unitPrice;
        $this->currency = $currency;

        return $this;
    }

    public function isActive(): bool { return $this->active; }
    public function setActive(bool $active): static { $this->active = $active; return $this; }

    public function getCreatedBy(): User { return $this->createdBy; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }

    #[Assert\Callback]
    public function validate(ExecutionContextInterface $context): void
    {
        foreach ($this->category->getAttributes() as $attribute) {
            if ($attribute->isRequired() && null === $this->getAttributeValue($attribute)) {
                $context->buildViolation(sprintf('%s boş olamaz.', $attribute->getName()))
                    ->atPath('attr_'.$attribute->getId())
                    ->addViolation();
            }
        }
        if (null !== $this->criticalLevel && bccomp($this->criticalLevel, '0', Quantity::SCALE) < 0) {
            $context->buildViolation('Kritik seviye negatif olamaz.')->atPath('criticalLevel')->addViolation();
        }
        if (null !== $this->criticalLevel && bccomp($this->criticalLevel, '99999999999.999', Quantity::SCALE) > 0) {
            $context->buildViolation('Kritik seviye çok büyük.')->atPath('criticalLevel')->addViolation();
        }
        if (null !== $this->unitPrice && bccomp($this->unitPrice, '0', 2) < 0) {
            $context->buildViolation('Fiyat negatif olamaz.')->atPath('unitPrice')->addViolation();
        }
        if (null !== $this->unitPrice && bccomp($this->unitPrice, '9999999999.99', 2) > 0) {
            $context->buildViolation('Fiyat çok büyük.')->atPath('unitPrice')->addViolation();
        }
    }
}
