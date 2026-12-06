<?php

namespace App\Service;

use App\Entity\Category;
use App\Entity\CategoryAttribute;
use App\Entity\StockItem;
use App\Enum\AttributeType;
use App\Util\Quantity;
use App\Util\TurkishText;

/**
 * Stok listesinde kategorinin teknik özelliklerine göre süzme. Değerler JSON'da tutulduğundan
 * (SQLite/PostgreSQL farkı olmasın diye) veritabanı sorgusundan sonra PHP'de uygulanır.
 *
 * Sorgu biçimi: ozellik[<alan id>][min], ozellik[<alan id>][max] (sayı), ozellik[<alan id>] (seçim/metin).
 */
final class StockItemFilter
{
    /**
     * Ham sorgu değerlerinden geçerli ölçütleri çıkarır. Kategoride olmayan alanlar, geçersiz sayılar
     * ve listede olmayan seçenekler yok sayılır.
     *
     * @param array<mixed> $raw
     *
     * @return list<array{attribute: CategoryAttribute, min: ?string, max: ?string, value: ?string}>
     */
    public function criteria(Category $category, array $raw): array
    {
        $criteria = [];
        foreach ($category->getAttributes() as $attribute) {
            $input = $raw[(string) $attribute->getId()] ?? null;
            if (null === $input) {
                continue;
            }

            $min = $max = $value = null;
            if (AttributeType::Number === $attribute->getType()) {
                if (!is_array($input)) {
                    continue;
                }
                $min = is_scalar($input['min'] ?? null) ? Quantity::fromInput((string) $input['min']) : null;
                $max = is_scalar($input['max'] ?? null) ? Quantity::fromInput((string) $input['max']) : null;
                if (null === $min && null === $max) {
                    continue;
                }
            } else {
                if (!is_scalar($input) || '' === $value = trim((string) $input)) {
                    continue;
                }
                if (AttributeType::Choice === $attribute->getType() && !in_array($value, $attribute->getChoices(), true)) {
                    continue;
                }
            }

            $criteria[] = ['attribute' => $attribute, 'min' => $min, 'max' => $max, 'value' => $value];
        }

        return $criteria;
    }

    /**
     * Tüm ölçütlere uyan kartlar (sıra korunur). Değeri girilmemiş kart, o alana ölçüt varsa elenir.
     *
     * @param StockItem[]                                                                              $items
     * @param list<array{attribute: CategoryAttribute, min: ?string, max: ?string, value: ?string}> $criteria
     *
     * @return StockItem[]
     */
    public function apply(array $items, array $criteria): array
    {
        if ([] === $criteria) {
            return array_values($items);
        }

        return array_values(array_filter($items, function (StockItem $item) use ($criteria): bool {
            foreach ($criteria as $criterion) {
                if (!$this->matches($item->getAttributeValue($criterion['attribute']), $criterion)) {
                    return false;
                }
            }

            return true;
        }));
    }

    /**
     * @param array<mixed> $raw
     * @param StockItem[]  $items
     *
     * @return StockItem[]
     */
    public function filter(array $items, Category $category, array $raw): array
    {
        return $this->apply($items, $this->criteria($category, $raw));
    }

    /** @param array{attribute: CategoryAttribute, min: ?string, max: ?string, value: ?string} $criterion */
    private function matches(?string $stored, array $criterion): bool
    {
        if (null === $stored || '' === $stored) {
            return false;
        }

        return match ($criterion['attribute']->getType()) {
            AttributeType::Number => $this->inRange(Quantity::parse($stored), $criterion['min'], $criterion['max']),
            AttributeType::Choice => $stored === $criterion['value'],
            AttributeType::Text => str_contains(TurkishText::normalize($stored), TurkishText::normalize((string) $criterion['value'])),
        };
    }

    private function inRange(?string $value, ?string $min, ?string $max): bool
    {
        if (null === $value) {
            return false;
        }

        return (null === $min || bccomp($value, $min, Quantity::SCALE) >= 0)
            && (null === $max || bccomp($value, $max, Quantity::SCALE) <= 0);
    }
}
