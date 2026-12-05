<?php

namespace App\Enum;

/** Stok birimleri (sabit liste). Miktarlar veritabanında 3 ondalıkla tutulur. */
enum Unit: string
{
    case Piece = 'adet';
    case Kilogram = 'kg';
    case Gram = 'g';
    case Metre = 'm';
    case Millimetre = 'mm';
    case SquareMetre = 'm2';
    case Litre = 'lt';
    case Set = 'takim';
    case Pack = 'paket';
    case Roll = 'rulo';

    public function label(): string
    {
        return match ($this) {
            self::Piece => 'Adet',
            self::Kilogram => 'Kilogram',
            self::Gram => 'Gram',
            self::Metre => 'Metre',
            self::Millimetre => 'Milimetre',
            self::SquareMetre => 'Metrekare',
            self::Litre => 'Litre',
            self::Set => 'Takım',
            self::Pack => 'Paket',
            self::Roll => 'Rulo',
        };
    }

    /** Miktarın yanında gösterilen kısa yazım: "12 adet", "3,5 kg", "2 m²". */
    public function symbol(): string
    {
        return match ($this) {
            self::Piece => 'adet',
            self::SquareMetre => 'm²',
            self::Set => 'takım',
            self::Pack => 'paket',
            self::Roll => 'rulo',
            default => $this->value,
        };
    }

    /** Adet, takım, paket ve rulo bölünemez; diğerleri ondalıklı olabilir. */
    public function allowsFraction(): bool
    {
        return !in_array($this, [self::Piece, self::Set, self::Pack, self::Roll], true);
    }
}
