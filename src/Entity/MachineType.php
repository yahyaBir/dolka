<?php

namespace App\Entity;

use App\Repository\MachineTypeRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/** Yöneticinin tanımladığı makine tipleri (Rotary Line, Compact Line, Dolum makinesi…). */
#[ORM\Entity(repositoryClass: MachineTypeRepository::class)]
#[UniqueEntity(fields: ['name'], message: 'Bu makine tipi zaten var.', repositoryMethod: 'findBySimilarName')]
class MachineType
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 100, unique: true)]
    #[Assert\NotBlank(message: 'Makine tipi adı boş olamaz.')]
    #[Assert\Length(max: 100)]
    private string $name = '';

    /** Pasif tipler yeni projelerde seçilemez, eski projelerde görünmeye devam eder. */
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
