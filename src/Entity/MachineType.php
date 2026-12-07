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

    /**
     * İş şablonu: bir projeden kopyalanan görev → alt görev → malzeme ağacı (bkz. ProjectTemplateService).
     * Kişi ve tarih tutulmaz; malzemeler stok kartı id'siyle.
     *
     * @var array{tasks: list<array<string, mixed>>}|null
     */
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $template = null;

    /** Şablonun alındığı proje kodu (bilgi amaçlı). */
    #[ORM\Column(length: 20, nullable: true)]
    private ?string $templateSource = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $templateUpdatedAt = null;

    public function __construct(string $name = '')
    {
        $this->setName($name);
    }

    public function getId(): ?int { return $this->id; }

    public function getName(): string { return $this->name; }
    public function setName(string $name): static { $this->name = trim($name); return $this; }

    public function isActive(): bool { return $this->active; }
    public function setActive(bool $active): static { $this->active = $active; return $this; }

    /** @return array{tasks: list<array<string, mixed>>}|null */
    public function getTemplate(): ?array { return $this->template; }
    public function getTemplateSource(): ?string { return $this->templateSource; }
    public function getTemplateUpdatedAt(): ?\DateTimeImmutable { return $this->templateUpdatedAt; }
    public function hasTemplate(): bool { return null !== $this->template && [] !== $this->template['tasks']; }

    /** @param array{tasks: list<array<string, mixed>>}|null $template */
    public function setTemplate(?array $template, ?string $source, ?\DateTimeImmutable $at): static
    {
        $this->template = $template;
        $this->templateSource = null === $template ? null : $source;
        $this->templateUpdatedAt = null === $template ? null : $at;

        return $this;
    }

    /** @return array{tasks: int, subTasks: int, materials: int} */
    public function getTemplateSize(): array
    {
        $size = ['tasks' => 0, 'subTasks' => 0, 'materials' => 0];
        foreach ($this->template['tasks'] ?? [] as $task) {
            ++$size['tasks'];
            foreach ($task['subTasks'] as $sub) {
                ++$size['subTasks'];
                $size['materials'] += count($sub['materials']);
            }
        }

        return $size;
    }

    public function __toString(): string { return $this->name; }
}
