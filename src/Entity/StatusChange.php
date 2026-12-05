<?php

namespace App\Entity;

use App\Enum\WorkStatus;
use App\Repository\StatusChangeRepository;
use Doctrine\ORM\Mapping as ORM;

/** Alt görev statü geçmişi: kim, ne zaman, hangi statüden hangisine, hangi notla. */
#[ORM\Entity(repositoryClass: StatusChangeRepository::class, readOnly: true)]
#[ORM\Index(name: 'idx_status_change_subtask', columns: ['sub_task_id', 'created_at'])]
class StatusChange
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private SubTask $subTask,
        #[ORM\Column(length: 20, enumType: WorkStatus::class)]
        private WorkStatus $fromStatus,
        #[ORM\Column(length: 20, enumType: WorkStatus::class)]
        private WorkStatus $toStatus,
        #[ORM\Column(length: 30)]
        private string $transition,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(onDelete: 'SET NULL')]
        private ?User $user,
        #[ORM\Column(length: 255, nullable: true)]
        private ?string $note = null,
        ?\DateTimeImmutable $at = null,
    ) {
        $this->createdAt = $at ?? new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getSubTask(): SubTask { return $this->subTask; }
    public function getFromStatus(): WorkStatus { return $this->fromStatus; }
    public function getToStatus(): WorkStatus { return $this->toStatus; }
    public function getTransition(): string { return $this->transition; }
    public function getUser(): ?User { return $this->user; }
    public function getNote(): ?string { return $this->note; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
}
