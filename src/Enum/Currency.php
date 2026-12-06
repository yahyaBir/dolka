<?php

namespace App\Enum;

enum Currency: string
{
    case Try = 'TRY';
    case Usd = 'USD';
    case Eur = 'EUR';

    public function symbol(): string
    {
        return match ($this) {
            self::Try => '₺',
            self::Usd => '$',
            self::Eur => '€',
        };
    }
}
