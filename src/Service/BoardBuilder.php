<?php

namespace App\Service;

use App\Entity\SubTask;
use App\Enum\WorkStatus;

/**
 * Kanban panosu: alt görevleri statü sütunlarına dağıtır ve sütun içinde sıralar.
 * Sıra: önce acil/yüksek öncelikli görevlerin işleri, sonra termini yakın olan, sonra proje ve görev içi sıra.
 */
final class BoardBuilder
{
    /** Sütunlar soldan sağa. İptal edilenler panoda gösterilmez. */
    public const COLUMNS = [
        WorkStatus::Todo,
        WorkStatus::InProgress,
        WorkStatus::OnHold,
        WorkStatus::Review,
        WorkStatus::Done,
    ];

    /** Tamamlandı sütununda kaç günlük iş gösterilir. */
    public const DONE_DAYS = 14;

    /**
     * @param SubTask[] $subTasks
     *
     * @return array<string, SubTask[]> statü değeri => kartlar (her sütun var, boş olabilir)
     */
    public function columns(array $subTasks): array
    {
        $columns = [];
        foreach (self::COLUMNS as $status) {
            $columns[$status->value] = [];
        }
        foreach ($subTasks as $subTask) {
            $key = $subTask->getStatus()->value;
            if (isset($columns[$key])) {
                $columns[$key][] = $subTask;
            }
        }

        foreach ($columns as $key => $cards) {
            usort($cards, WorkStatus::Done->value === $key ? self::compareDone(...) : self::compareOpen(...));
            $columns[$key] = $cards;
        }

        return $columns;
    }

    private static function compareOpen(SubTask $a, SubTask $b): int
    {
        return [
            -$a->getTask()->getPriority()->weight(),
            null === $a->getDueDate() ? 1 : 0,
            $a->getDueDate(),
            $a->getProject()->getCode(),
            $a->getTask()->getNumber(),
            $a->getPosition(),
            $a->getId(),
        ] <=> [
            -$b->getTask()->getPriority()->weight(),
            null === $b->getDueDate() ? 1 : 0,
            $b->getDueDate(),
            $b->getProject()->getCode(),
            $b->getTask()->getNumber(),
            $b->getPosition(),
            $b->getId(),
        ];
    }

    /** Tamamlananlar: en son biten üstte. */
    private static function compareDone(SubTask $a, SubTask $b): int
    {
        return [$b->getCompletedAt(), $b->getId()] <=> [$a->getCompletedAt(), $a->getId()];
    }
}
