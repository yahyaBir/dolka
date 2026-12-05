<?php

namespace App\Entity;

use App\Repository\SupplierRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/** Malzemenin alındığı tedarikçi firma ve iletişim bilgileri. */
#[ORM\Entity(repositoryClass: SupplierRepository::class)]
#[UniqueEntity(fields: ['name'], message: 'Bu tedarikçi zaten var.', repositoryMethod: 'findBySimilarName')]
class Supplier
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 120, unique: true)]
    #[Assert\NotBlank(message: 'Firma adı boş olamaz.')]
    #[Assert\Length(max: 120)]
    private string $name = '';

    #[ORM\Column(length: 80, nullable: true)]
    #[Assert\Length(max: 80)]
    private ?string $contactName = null;

    #[ORM\Column(length: 30, nullable: true)]
    #[Assert\Length(max: 30)]
    private ?string $phone = null;

    #[ORM\Column(length: 120, nullable: true)]
    #[Assert\Email(message: 'Geçerli bir e-posta adresi yazın.')]
    #[Assert\Length(max: 120)]
    private ?string $email = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $notes = null;

    #[ORM\Column]
    private bool $active = true;

    public function __construct(string $name = '')
    {
        $this->setName($name);
    }

    public function getId(): ?int { return $this->id; }
    public function getName(): string { return $this->name; }
    public function setName(string $name): static { $this->name = trim($name); return $this; }
    public function getContactName(): ?string { return $this->contactName; }
    public function setContactName(?string $v): static { $this->contactName = self::clean($v); return $this; }
    public function getPhone(): ?string { return $this->phone; }
    public function setPhone(?string $v): static { $this->phone = self::clean($v); return $this; }
    public function getEmail(): ?string { return $this->email; }
    public function setEmail(?string $v): static { $this->email = self::clean($v); return $this; }
    public function getNotes(): ?string { return $this->notes; }
    public function setNotes(?string $v): static { $this->notes = self::clean($v); return $this; }
    public function isActive(): bool { return $this->active; }
    public function setActive(bool $active): static { $this->active = $active; return $this; }
    public function __toString(): string { return $this->name; }

    private static function clean(?string $v): ?string
    {
        $v = null === $v ? null : trim($v);

        return '' === $v ? null : $v;
    }
}
