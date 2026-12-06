<?php

namespace App\Enum;

enum Department: string
{
    case Design = 'design';
    case Machining = 'machining';
    case Welding = 'welding';
    case Assembly = 'assembly';
    case Electrical = 'electrical';
    case Testing = 'testing';
    case Warehouse = 'warehouse';
    case Management = 'management';

    public function label(): string
    {
        return match ($this) {
            self::Design => 'Çizim / Tasarım',
            self::Machining => 'Torna / Talaşlı imalat',
            self::Welding => 'Kaynak / Sac işleme',
            self::Assembly => 'Montaj',
            self::Electrical => 'Elektrik / Otomasyon',
            self::Testing => 'Test / Kalite',
            self::Warehouse => 'Depo',
            self::Management => 'Yönetim / Planlama',
        };
    }
}
