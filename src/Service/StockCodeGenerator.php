<?php

namespace App\Service;

use App\Entity\StockItem;

/**
 * Stok kodu: kategori kısaltması + kategori içi sıra → SAC-0001, PNM-0012.
 * Sayaç kategori id'sine bağlıdır; kısaltma sonradan değişse de numaralar çakışmaz.
 */
final class StockCodeGenerator
{
    public function __construct(private readonly SequenceGenerator $sequence)
    {
    }

    public function assign(StockItem $item): void
    {
        $category = $item->getCategory();
        $categoryId = $category->getId() ?? throw new \LogicException('Kategori kaydedilmiş olmalı.');

        $item->assignCode(sprintf('%s-%04d', $category->getPrefix(), $this->sequence->next('stock_code:'.$categoryId)));
    }
}
