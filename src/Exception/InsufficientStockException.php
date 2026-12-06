<?php

namespace App\Exception;

use App\Entity\TaskMaterial;
use App\Util\Quantity;

/**
 * Alt görevin malzemelerinden en az biri için stok yetmiyor. Hiçbir stok değişikliği yapılmadan atılır.
 */
final class InsufficientStockException extends \InvalidArgumentException
{
    /** @param list<array{material: TaskMaterial, available: string, needed: string}> $shortages */
    public function __construct(private readonly array $shortages)
    {
        $lines = array_map(static function (array $s): string {
            $item = $s['material']->getItem();
            $unit = $item->getUnit()->symbol();

            return sprintf('%s %s — gereken %s %s, mevcut %s %s', $item->getCode(), $item->getName(), Quantity::format($s['needed']), $unit, Quantity::format($s['available']), $unit);
        }, $shortages);

        parent::__construct("Stok yetersiz:\n".implode("\n", $lines));
    }

    /** @return list<array{material: TaskMaterial, available: string, needed: string}> */
    public function getShortages(): array
    {
        return $this->shortages;
    }
}
