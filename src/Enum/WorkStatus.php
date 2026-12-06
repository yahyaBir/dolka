<?php

namespace App\Enum;

/** Görev ve alt görevlerin ortak statüleri. Alt görevde workflow ile değişir, görevde hesaplanır. */
enum WorkStatus: string
{
    case Todo = 'todo';
    case InProgress = 'in_progress';
    case OnHold = 'on_hold';
    case Review = 'review';
    case Done = 'done';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Todo => 'Yapılacak',
            self::InProgress => 'Devam ediyor',
            self::OnHold => 'Beklemede',
            self::Review => 'Kontrolde',
            self::Done => 'Tamamlandı',
            self::Cancelled => 'İptal',
        };
    }

    /** Arayüzde rozet rengi için anahtar (app.css: .status--*). */
    public function tone(): string
    {
        return match ($this) {
            self::Todo => 'todo',
            self::InProgress => 'progress',
            self::OnHold => 'hold',
            self::Review => 'review',
            self::Done => 'done',
            self::Cancelled => 'cancelled',
        };
    }

    /** Hâlâ üzerinde çalışılması beklenen (kapanmamış) statüler. */
    public function isOpen(): bool
    {
        return !in_array($this, [self::Done, self::Cancelled], true);
    }
}
