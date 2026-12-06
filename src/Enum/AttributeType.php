<?php

namespace App\Enum;

/** Kategoriye özel teknik özellik alanının türü (örn. Sac → Kalınlık: sayı, mm). */
enum AttributeType: string
{
    case Number = 'number';
    case Text = 'text';
    case Choice = 'choice';

    public function label(): string
    {
        return match ($this) {
            self::Number => 'Sayı',
            self::Text => 'Metin',
            self::Choice => 'Seçim listesi',
        };
    }
}
