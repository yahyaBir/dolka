<?php

namespace App\Entity;

use App\Repository\BrandRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/** Üretici marka: Festo, SMC, Omron, Siemens… */
#[ORM\Entity(repositoryClass: BrandRepository::class)]
#[UniqueEntity(fields: ['name'], message: 'Bu marka zaten var.', repositoryMethod: 'findBySimilarName')]
class Brand
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 80, unique: true)]
    #[Assert\NotBlank(message: 'Marka adı boş olamaz.')]
    #[Assert\Length(max: 80)]
    private string $name = '';

    #[ORM\Column]
    private bool $active = true;

    public function __construct(string $name = '')
    {
        $this->setName($name);
    }

    public function getId(): ?int { return $this->id; }
    public function getName(): string { return $this->name; }
    public function setName(string $name): static { $this->name = trim($name); return $this; }
    public function isActive(): bool { return $this->active; }
    public function setActive(bool $active): static { $this->active = $active; return $this; }
    public function __toString(): string { return $this->name; }
}
