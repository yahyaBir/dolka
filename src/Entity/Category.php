<?php

namespace App\Entity;

use App\Enum\Unit;
use App\Repository\CategoryRepository;
use App\Util\TurkishText;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Stok kategorisi (tek seviye): Sac, Profil, Mil, Pnömatik, Elektrik…
 * Her kategori kendi teknik özellik alanlarını tanımlar; stok kodları kategori kısaltmasıyla başlar (SAC-0001).
 */
#[ORM\Entity(repositoryClass: CategoryRepository::class)]
#[UniqueEntity(fields: ['name'], message: 'Bu kategori zaten var.', repositoryMethod: 'findBySimilarName')]
#[UniqueEntity(fields: ['prefix'], message: 'Bu kısaltma başka bir kategoride kullanılıyor.')]
class Category
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 80, unique: true)]
    #[Assert\NotBlank(message: 'Kategori adı boş olamaz.')]
    #[Assert\Length(max: 80)]
    private string $name = '';

    /** Stok kodunun başı: SAC → SAC-0001. 2–5 büyük harf. */
    #[ORM\Column(length: 5, unique: true)]
    #[Assert\NotBlank(message: 'Kısaltma boş olamaz.')]
    #[Assert\Regex('/^[A-Z]{2,5}$/', message: 'Kısaltma 2–5 harf olmalı (örn. SAC).')]
    private string $prefix = '';

    #[ORM\Column(length: 10, enumType: Unit::class)]
    private Unit $defaultUnit = Unit::Piece;

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    private ?string $description = null;

    #[ORM\Column]
    private bool $active = true;

    /** @var Collection<int, CategoryAttribute> */
    #[ORM\OneToMany(targetEntity: CategoryAttribute::class, mappedBy: 'category', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => 'ASC', 'id' => 'ASC'])]
    #[Assert\Valid]
    private Collection $attributes;

    public function __construct(string $name = '', string $prefix = '')
    {
        $this->attributes = new ArrayCollection();
        $this->setName($name);
        $this->setPrefix($prefix);
    }

    public function getId(): ?int { return $this->id; }

    public function getName(): string { return $this->name; }
    public function setName(string $name): static { $this->name = trim($name); return $this; }

    public function getPrefix(): string { return $this->prefix; }

    /** "şaft" → "SAFT": Türkçe harfler sadeleşir, büyük harfe çevrilir. */
    public function setPrefix(string $prefix): static
    {
        $this->prefix = strtoupper(TurkishText::toAscii(trim($prefix)));

        return $this;
    }

    public function getDefaultUnit(): Unit { return $this->defaultUnit; }
    public function setDefaultUnit(Unit $unit): static { $this->defaultUnit = $unit; return $this; }

    public function getDescription(): ?string { return $this->description; }
    public function setDescription(?string $description): static { $this->description = $description ? trim($description) : null; return $this; }

    public function isActive(): bool { return $this->active; }
    public function setActive(bool $active): static { $this->active = $active; return $this; }

    /** @return Collection<int, CategoryAttribute> */
    public function getAttributes(): Collection { return $this->attributes; }

    public function addAttribute(CategoryAttribute $attribute): static
    {
        if (!$this->attributes->contains($attribute)) {
            $this->attributes->add($attribute);
            $attribute->setCategory($this);
            if (0 === $attribute->getPosition()) {
                $attribute->setPosition($this->attributes->count());
            }
        }

        return $this;
    }

    public function removeAttribute(CategoryAttribute $attribute): static
    {
        $this->attributes->removeElement($attribute);

        return $this;
    }

    public function findAttribute(int $id): ?CategoryAttribute
    {
        foreach ($this->attributes as $attribute) {
            if ($attribute->getId() === $id) {
                return $attribute;
            }
        }

        return null;
    }

    public function __toString(): string { return $this->name; }
}
