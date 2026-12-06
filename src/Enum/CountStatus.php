<?php

namespace App\Enum;

enum CountStatus: string
{
    case Open = 'open';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Devam ediyor',
            self::Completed => 'Onaylandı',
            self::Cancelled => 'İptal edildi',
        };
    }
}
