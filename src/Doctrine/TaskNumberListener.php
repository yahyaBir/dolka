<?php

namespace App\Doctrine;

use App\Entity\Task;
use App\Service\SequenceGenerator;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsEntityListener;
use Doctrine\ORM\Events;

/** Görev kaydedilirken proje içindeki sıra numarasını (#1, #2…) atomik sayaçtan verir. */
#[AsEntityListener(event: Events::prePersist, method: 'prePersist', entity: Task::class)]
final class TaskNumberListener
{
    public function __construct(private readonly SequenceGenerator $sequence)
    {
    }

    public function prePersist(Task $task): void
    {
        if (null !== $task->getNumber()) {
            return;
        }

        $projectId = $task->getProject()->getId()
            ?? throw new \LogicException('Görev eklemeden önce proje kaydedilmiş olmalı.');

        $task->assignNumber($this->sequence->next('task_number:'.$projectId));
    }
}
