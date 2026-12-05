<?php

namespace App\Twig;

use App\Enum\Currency;
use App\Enum\Unit;
use App\Util\Quantity;
use Twig\Attribute\AsTwigFilter;

final class StockExtension
{
    /** {{ item.quantity|qty(item.unit) }} → "1.234,5 kg"; birim verilmezse yalnızca sayı. */
    #[AsTwigFilter('qty')]
    public function quantity(?string $value, ?Unit $unit = null): string
    {
        if (null === $value || '' === $value) {
            return '—';
        }

        return trim(Quantity::format($value).' '.($unit?->symbol() ?? ''));
    }

    /** {{ item.unitPrice|money(item.currency) }} → "1.250,00 ₺" */
    #[AsTwigFilter('money')]
    public function money(?string $value, Currency $currency = Currency::Try): string
    {
        if (null === $value || '' === $value) {
            return '—';
        }

        return number_format((float) $value, 2, ',', '.').' '.$currency->symbol();
    }
}
