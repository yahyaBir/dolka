<?php

namespace App\Entity;

use App\Enum\ProjectStatus;
use App\Enum\WorkStatus;
use App\Repository\ProjectRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/** Bir müşteri siparişi / makine. Kod: PRJ-2026-003 (yıl + yıl içi sıra). */
#[ORM\Entity(repositoryClass: ProjectRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_project_year_seq', columns: ['code_year', 'code_sequence'])]
#[Assert\Expression(
    'this.getStartDate() === null or this.getDueDate() === null or this.getDueDate() >= this.getStartDate()',
    message: 'Termin, başlangıç tarihinden önce olamaz.',
)]
class Project
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 20, unique: true)]
    private string $code = '';

    #[ORM\Column]
    private int $codeYear = 0;

    #[ORM\Column]
    private int $codeSequence = 0;

    #[ORM\Column(length: 150)]
    #[Assert\NotBlank(message: 'Proje adı boş olamaz.')]
    #[Assert\Length(max: 150)]
    private string $name = '';

    #[ORM\Column(length: 150, nullable: true)]
    #[Assert\Length(max: 150)]
    private ?string $customer = null;

    #[ORM\ManyToOne]
    private ?MachineType $machineType = null;

    #[ORM\ManyToOne]
    private ?User $manager = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $startDate = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $dueDate = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description = null;

    #[ORM\Column(length: 20, enumType: ProjectStatus::class)]
    private ProjectStatus $status = ProjectStatus::Planning;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private User $createdBy;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    /** @var Collection<int, Task> */
    #[ORM\OneToMany(targetEntity: Task::class, mappedBy: 'project', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['number' => 'ASC'])]
    private Collection $tasks;

    public function __construct(User $createdBy)
    {
        $this->createdBy = $createdBy;
        $this->createdAt = new \DateTimeImmutable();
        $this->tasks = new ArrayCollection();
    }

    public static function formatCode(int $year, int $sequence): string
    {
        return sprintf('PRJ-%d-%03d', $year, $sequence);
    }

    /** Kod yalnızca bir kez, kayıt sırasında atanır. */
    public function assignCode(int $year, int $sequence): void
    {
        if ('' !== $this->code) {
            throw new \LogicException('Proje kodu zaten atanmış.');
        }
        $this->codeYear = $year;
        $this->codeSequence = $sequence;
        $this->code = self::formatCode($year, $sequence);
    }

    public function getId(): ?int { return $this->id; }
    public function getCode(): string { return $this->code; }
    public function getCodeYear(): int { return $this->codeYear; }
    public function getCodeSequence(): int { return $this->codeSequence; }

    public function getName(): string { return $this->name; }
    public function setName(string $name): static { $this->name = trim($name); return $this; }

    public function getCustomer(): ?string { return $this->customer; }
    public function setCustomer(?string $customer): static { $this->customer = $customer ? trim($customer) : null; return $this; }

    public function getMachineType(): ?MachineType { return $this->machineType; }
    public function setMachineType(?MachineType $machineType): static { $this->machineType = $machineType; return $this; }

    public function getManager(): ?User { return $this->manager; }
    public function setManager(?User $manager): static { $this->manager = $manager; return $this; }

    public function getStartDate(): ?\DateTimeImmutable { return $this->startDate; }
    public function setStartDate(?\DateTimeImmutable $startDate): static { $this->startDate = $startDate; return $this; }

    public function getDueDate(): ?\DateTimeImmutable { return $this->dueDate; }
    public function setDueDate(?\DateTimeImmutable $dueDate): static { $this->dueDate = $dueDate; return $this; }

    public function getDescription(): ?string { return $this->description; }
    public function setDescription(?string $description): static { $this->description = $description; return $this; }

    public function getStatus(): ProjectStatus { return $this->status; }
    public function setStatus(ProjectStatus $status): static { $this->status = $status; return $this; }

    public function getCreatedBy(): User { return $this->createdBy; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }

    /** @return Collection<int, Task> */
    public function getTasks(): Collection { return $this->tasks; }

    public function addTask(Task $task): static
    {
        if (!$this->tasks->contains($task)) {
            $this->tasks->add($task);
        }

        return $this;
    }

    public function removeTask(Task $task): static
    {
        $this->tasks->removeElement($task);

        return $this;
    }

    /** @return list<SubTask> İptal edilmemiş tüm alt görevler. */
    public function getActiveSubTasks(): array
    {
        $result = [];
        foreach ($this->tasks as $task) {
            foreach ($task->getSubTasks() as $sub) {
                if (WorkStatus::Cancelled !== $sub->getStatus()) {
                    $result[] = $sub;
                }
            }
        }

        return $result;
    }

    /** Tamamlanan / iptal edilmemiş alt görev oranı (0–100). Alt görev yoksa 0. */
    public function getProgress(): int
    {
        $active = $this->getActiveSubTasks();
        if ([] === $active) {
            return 0;
        }
        $done = count(array_filter($active, static fn (SubTask $s) => WorkStatus::Done === $s->getStatus()));

        return (int) floor($done * 100 / count($active));
    }

    /** Henüz bitmemiş (tamamlanmamış, iptal edilmemiş) alt görev sayısı. */
    public function countOpenSubTasks(): int
    {
        return count(array_filter($this->getActiveSubTasks(), static fn (SubTask $s) => WorkStatus::Done !== $s->getStatus()));
    }

    #[Assert\Callback]
    public function validateCompletion(ExecutionContextInterface $context): void
    {
        if (ProjectStatus::Completed === $this->status && 0 < $open = $this->countOpenSubTasks()) {
            $context->buildViolation('Bitmemiş {{ count }} alt görev varken proje tamamlanamaz. Önce bu işleri bitirin veya iptal edin.')
                ->setParameter('{{ count }}', (string) $open)
                ->atPath('status')
                ->addViolation();
        }
    }

    public function isOverdue(?\DateTimeImmutable $today = null): bool
    {
        $today ??= new \DateTimeImmutable('today');

        return null !== $this->dueDate && $this->status->isOpen() && $this->dueDate < $today;
    }
}
