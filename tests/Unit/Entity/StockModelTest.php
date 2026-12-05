<?php

namespace App\Tests\Unit\Entity;

use App\Entity\Category;
use App\Entity\CategoryAttribute;
use App\Entity\StockItem;
use App\Entity\User;
use App\Enum\AttributeType;
use App\Enum\Currency;
use App\Enum\Unit;
use PHPUnit\Framework\TestCase;

final class StockModelTest extends TestCase
{
    private function attribute(string $name, AttributeType $type, int $id): CategoryAttribute
    {
        $a = new CategoryAttribute($name, $type);
        (new \ReflectionProperty(CategoryAttribute::class, 'id'))->setValue($a, $id);

        return $a;
    }

    public function testCategoryPrefixIsNormalised(): void
    {
        self::assertSame('SAFT', (new Category('Şaft', ' şaft '))->getPrefix());
        self::assertSame('CELIK', (new Category('Çelik', 'çelik'))->getPrefix());
    }

    public function testAttributesGetPositionsInOrder(): void
    {
        $c = new Category('Sac', 'SAC');
        $c->addAttribute($a = new CategoryAttribute('Kalınlık'));
        $c->addAttribute($b = new CategoryAttribute('Kalite', AttributeType::Choice));
        self::assertSame([1, 2], [$a->getPosition(), $b->getPosition()]);
        self::assertSame($c, $b->getCategory());
    }

    public function testChoicesAreCleaned(): void
    {
        $a = (new CategoryAttribute('Kalite', AttributeType::Choice))->setChoicesText("DKP\n Paslanmaz 304 \n\nDKP\r\nGalvaniz");
        self::assertSame(['DKP', 'Paslanmaz 304', 'Galvaniz'], $a->getChoices());
        self::assertSame("DKP\nPaslanmaz 304\nGalvaniz", $a->getChoicesText());
    }

    public function testAttributeFormat(): void
    {
        $thickness = $this->attribute('Kalınlık', AttributeType::Number, 1)->setUnit('mm');
        self::assertSame('2,5 mm', $thickness->format('2.500'));
        self::assertSame('20 mm', $thickness->format('20.000'));
        self::assertSame('—', $thickness->format(null));
        self::assertSame('DKP', $this->attribute('Kalite', AttributeType::Choice, 2)->format('DKP'));
    }

    public function testAttributeValuesAreStoredByIdAndNormalised(): void
    {
        $category = new Category('Sac', 'SAC');
        $category->addAttribute($thickness = $this->attribute('Kalınlık', AttributeType::Number, 11)->setUnit('mm'));
        $category->addAttribute($quality = $this->attribute('Kalite', AttributeType::Text, 12));
        $item = new StockItem($category, new User());

        $item->setAttributeValue($thickness, '2,5')->setAttributeValue($quality, ' DKP ');
        self::assertSame(['11' => '2.500', '12' => 'DKP'], $item->getAttributeValues());
        self::assertSame(['2,5 mm', 'DKP'], array_column($item->getFormattedAttributes(), 'value'));

        $item->setAttributeValue($quality, '');
        self::assertSame(['11' => '2.500'], $item->getAttributeValues(), 'Boş değer silinir');
    }

    public function testNewItemTakesCategoryDefaultUnit(): void
    {
        $item = new StockItem((new Category('Profil', 'PRF'))->setDefaultUnit(Unit::Metre), new User());
        self::assertSame(Unit::Metre, $item->getUnit());
        self::assertSame('0.000', $item->getQuantity());
    }

    public function testCriticalLevel(): void
    {
        $item = new StockItem(new Category('Mil', 'MIL'), new User());
        self::assertFalse($item->isCritical(), 'Seviye yoksa kritik değil');
        self::assertTrue($item->isOutOfStock());

        $item->setCriticalLevel('5');
        $item->applyQuantity('5');
        self::assertTrue($item->isCritical(), 'Eşitken kritik');
        $item->applyQuantity('5.001');
        self::assertFalse($item->isCritical());
    }

    public function testPriceUpdatedAtChangesOnlyWithPrice(): void
    {
        $item = new StockItem(new Category('Mil', 'MIL'), new User());
        $t1 = new \DateTimeImmutable('2026-12-01');
        $t2 = new \DateTimeImmutable('2026-12-05');

        $item->setPrice('120.5', Currency::Try, $t1);
        self::assertSame('120.50', $item->getUnitPrice());
        self::assertEquals($t1, $item->getPriceUpdatedAt());

        $item->setPrice('120.50', Currency::Try, $t2);
        self::assertEquals($t1, $item->getPriceUpdatedAt(), 'Aynı fiyat tarihi değiştirmez');

        $item->setPrice('120.50', Currency::Eur, $t2);
        self::assertEquals($t2, $item->getPriceUpdatedAt(), 'Para birimi değişti');

        $item->setPrice(null, Currency::Eur, $t2);
        self::assertNull($item->getPriceUpdatedAt());
    }

    public function testSamePriceFromDatabaseWithoutTrailingZerosKeepsDate(): void
    {
        $item = new StockItem(new Category('Mil', 'MIL'), new User());
        $t1 = new \DateTimeImmutable('2026-12-01');
        $item->setPrice('100', Currency::Try, $t1);
        // SQLite "100.00" yerine "100" döndürür
        (new \ReflectionProperty(StockItem::class, 'unitPrice'))->setValue($item, '100');

        $item->setPrice('100.00', Currency::Try, new \DateTimeImmutable('2026-12-05'));
        self::assertEquals($t1, $item->getPriceUpdatedAt());
    }

    public function testUnitFraction(): void
    {
        self::assertFalse(Unit::Piece->allowsFraction());
        self::assertTrue(Unit::Kilogram->allowsFraction());
        self::assertSame('m²', Unit::SquareMetre->symbol());
    }
}
