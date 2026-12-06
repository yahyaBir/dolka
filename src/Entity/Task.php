<?php

namespace App\Entity;

use App\Enum\Priority;
use App\Enum\WorkStatus;
use App\Repository\TaskRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Projenin bir iş paketi (örn. "Şasi imalatı").
 * Statüsü elle değiştirilmez; alt görevlerden TaskStatusCalculator ile hesaplanır.
 */
#[ORM\Entity(repositoryClass: TaskRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_task_project_number', columns: ['project_id', 'number'])]
class Task
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'tasks')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Project $project;

    /** Proje içindeki sıra numarası (#1, #2…). Kayıt sırasında TaskNumberListener atar. */
    #[ORM\Column]
    private ?int $number = null;

    #[ORM\Column(length: 150)]
    #[Assert\NotBlank(message: 'Görev başlığı boş olamaz.')]
    #[Assert\Length(max: 150)]
    private string $title = '';

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description = null;

    #[ORM\Column(length: 10, enumType: Priority::class)]
    private Priority $priority = Priority::Normal;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $dueDate = null;

    #[ORM\Column(length: 20, enumType: WorkStatus::class)]
    private WorkStatus $status = WorkStatus::Todo;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private User $createdBy;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    /** @var Collection<int, SubTask> */
    #[ORM\OneToMany(targetEntity: SubTask::class, mappedBy: 'task', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => 'ASC', 'id' => 'ASC'])]
    private Collection $subTasks;

    /** @var Collection<int, TaskMaterial> */
    #[ORM\OneToMany(targetEntity: TaskMaterial::class, mappedBy: 'task', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['id' => 'ASC'])]
    private Collection $materials;

    public function __construct(Project $project, User $createdBy)
    {
        $this->project = $project;
        $this->createdBy = $createdBy;
        $this->createdAt = new \DateTimeImmutable();
        $this->subTasks = new ArrayCollection();
        $this->materials = new ArrayCollection();
        $project->addTask($this);
    }

    public function getId(): ?int { return $this->id; }
    public function getProject(): Project { return $this->project; }
    public function getNumber(): ?int { return $this->number; }

    /** Numara yalnızca bir kez atanır. */
    public function assignNumber(int $number): void
    {
        if (null !== $this->number) {
            throw new \LogicException('Görev numarası zaten atanmış.');
        }
        $this->number = $number;
    }

    /** Örn. "PRJ-2026-003 #4" */
    public function getKey(): string { return $this->project->getCode().' #'.$this->number; }

    public function getTitle(): string { return $this->title; }
    public function setTitle(string $title): static { $this->title = trim($title); return $this; }

    public function getDescription(): ?string { return $this->description; }
    public function setDescription(?string $description): static { $this->description = $description; return $this; }

    public function getPriority(): Priority { return $this->priority; }
    public function setPriority(Priority $priority): static { $this->priority = $priority; return $this; }

    public function getDueDate(): ?\DateTimeImmutable { return $this->dueDate; }
    public function setDueDate(?\DateTimeImmutable $dueDate): static { $this->dueDate = $dueDate; return $this; }

    public function getStatus(): WorkStatus { return $this->status; }

    /** Yalnızca TaskStatusCalculator kullanır. */
    public function setStatus(WorkStatus $status): static { $this->status = $status; return $this; }

    public function getCreatedBy(): User { return $this->createdBy; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }

    /** @return Collection<int, SubTask> */
    public function getSubTasks(): Collection { return $this->subTasks; }

    public function addSubTask(SubTask $subTask): static
    {
        if (!$this->subTasks->contains($subTask)) {
            $this->subTasks->add($subTask);
        }

        return $this;
    }

    public function removeSubTask(SubTask $subTask): static
    {
        $this->subTasks->removeElement($subTask);

        return $this;
    }

    /** @return Collection<int, TaskMaterial> */
    public function getMaterials(): Collection { return $this->materials; }

    public function addMaterial(TaskMaterial $material): static
    {
        if (!$this->materials->contains($material)) {
            $this->materials->add($material);
        }

        return $this;
    }

    public function removeMaterial(TaskMaterial $material): static
    {
        $this->materials->removeElement($material);

        return $this;
    }

    public function nextSubTaskPosition(): int
    {
        $max = 0;
        foreach ($this->subTasks as $s) {
            $max = max($max, $s->getPosition());
        }

        return $max + 1;
    }

    /** @return array{done: int, total: int} İptal edilenler hariç. */
    public function getSubTaskCounts(): array
    {
        $total = 0;
        $done = 0;
        foreach ($this->subTasks as $s) {
            if (WorkStatus::Cancelled === $s->getStatus()) {
                continue;
            }
            ++$total;
            if (WorkStatus::Done === $s->getStatus()) {
                ++$done;
            }
        }

        return ['done' => $done, 'total' => $total];
    }

    public function isOverdue(?\DateTimeImmutable $today = null): bool
    {
        $today ??= new \DateTimeImmutable('today');

        return null !== $this->dueDate && $this->status->isOpen() && $this->dueDate < $today;
    }
}
