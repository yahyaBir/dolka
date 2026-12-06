<?php

namespace App\Service;

use App\Entity\SubTask;
use App\Entity\Task;
use App\Enum\WorkStatus;

/**
 * Görev statüsünü alt görevlerden hesaplar. Kurallar (İptal edilenler yok sayılır):
 *
 *  - Hiç alt görev yok                         → Yapılacak
 *  - Hepsi iptal                               → İptal
 *  - Hepsi tamamlandı                          → Tamamlandı
 *  - Biri bile "Devam ediyor"                  → Devam ediyor
 *  - Kalanların (bitmeyenlerin) hepsi kontrolde → Kontrolde
 *  - Kalanların hepsi beklemede                → Beklemede
 *  - Hepsi "Yapılacak"                         → Yapılacak
 *  - Diğer karışık durumlar (bir kısmı bitti…) → Devam ediyor
 */
final class TaskStatusCalculator
{
    /** @param iterable<WorkStatus> $statuses */
    public static function calculate(iterable $statuses): WorkStatus
    {
        $all = [...$statuses];
        if ([] === $all) {
            return WorkStatus::Todo;
        }

        $active = array_values(array_filter($all, static fn (WorkStatus $s) => WorkStatus::Cancelled !== $s));
        if ([] === $active) {
            return WorkStatus::Cancelled;
        }

        $remaining = array_values(array_filter($active, static fn (WorkStatus $s) => WorkStatus::Done !== $s));
        if ([] === $remaining) {
            return WorkStatus::Done;
        }

        if (in_array(WorkStatus::InProgress, $remaining, true)) {
            return WorkStatus::InProgress;
        }

        foreach ([WorkStatus::Review, WorkStatus::OnHold] as $uniform) {
            if ($remaining === array_fill(0, count($remaining), $uniform)) {
                return $uniform;
            }
        }

        if (count($remaining) === count($active) && $remaining === array_fill(0, count($remaining), WorkStatus::Todo)) {
            return WorkStatus::Todo;
        }

        return WorkStatus::InProgress;
    }

    /** Görevin statüsünü günceller; değiştiyse true döner. */
    public function refresh(Task $task): bool
    {
        $new = self::calculate(array_map(static fn (SubTask $s) => $s->getStatus(), $task->getSubTasks()->toArray()));
        if ($new === $task->getStatus()) {
            return false;
        }
        $task->setStatus($new);

        return true;
    }
}
