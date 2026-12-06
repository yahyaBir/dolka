<?php

namespace App\Enum;

/**
 * Stok hareketi türleri. Faz 4'te yalnızca Açılış kullanılır; giriş/çıkış/düzeltme/sayım Faz 5'te,
 * alt görev tüketimi ve iadesi Faz 6'da gelir.
 */
enum MovementType: string
{
    case Opening = 'opening';
    case In = 'in';
    case Out = 'out';
    case Adjustment = 'adjustment';
    case Count = 'count';
    case Consumption = 'consumption';
    case Return = 'return';

    public function label(): string
    {
        return match ($this) {
            self::Opening => 'Açılış',
            self::In => 'Giriş',
            self::Out => 'Çıkış',
            self::Adjustment => 'Düzeltme',
            self::Count => 'Sayım farkı',
            self::Consumption => 'İşte kullanım',
            self::Return => 'İade',
        };
    }
}
