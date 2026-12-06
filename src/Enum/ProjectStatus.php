<?php

namespace App\Enum;

enum ProjectStatus: string
{
    case Planning = 'planning';
    case InProduction = 'in_production';
    case OnHold = 'on_hold';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Planning => 'Planlama',
            self::InProduction => 'Üretimde',
            self::OnHold => 'Beklemede',
            self::Completed => 'Tamamlandı',
            self::Cancelled => 'İptal',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Planning => 'todo',
            self::InProduction => 'progress',
            self::OnHold => 'hold',
            self::Completed => 'done',
            self::Cancelled => 'cancelled',
        };
    }

    public function isOpen(): bool
    {
        return !in_array($this, [self::Completed, self::Cancelled], true);
    }
}
