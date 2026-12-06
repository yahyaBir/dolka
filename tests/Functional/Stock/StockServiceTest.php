<?php

namespace App\Tests\Functional\Stock;

use App\Entity\StockMovement;
use App\Entity\User;
use App\Enum\AttributeType;
use App\Enum\MovementType;
use App\Enum\Unit;
use App\Service\StockService;
use App\Tests\Support\DatabaseTestCase;

/** Stok miktarı yalnızca StockService ile ve her seferinde hareket kaydıyla değişir. */
final class StockServiceTest extends DatabaseTestCase
{
    private function service(): StockService
    {
        return static::getContainer()->get(StockService::class);
    }

    /** @return StockMovement[] */
    private function movements(): array
    {
        return $this->em->getRepository(StockMovement::class)->findBy([], ['id' => 'ASC']);
    }

    public function testCreateAssignsCodePerCategoryAndRecordsOpening(): void
    {
        $sac = $this->makeCategory('Sac', 'SAC', ['Kalınlık' => [AttributeType::Number, 'mm']], Unit::Kilogram);
        $mil = $this->makeCategory('Mil', 'MIL');
        $clerk = $this->makeUser('depocu', User::ROLE_DEPO);

        $a = $this->makeStockItem($sac, 'DKP 2mm', '125,5', $clerk);
        $b = $this->makeStockItem($sac, 'DKP 3mm', '0', $clerk);
        $c = $this->makeStockItem($mil, 'Ø20 mil', '4', $clerk);

        self::assertSame(['SAC-0001', 'SAC-0002', 'MIL-0001'], [$a->getCode(), $b->getCode(), $c->getCode()]);
        self::assertSame('125.500', $this->reload($a)->getQuantity());

        $opening = $this->movements()[0];
        self::assertSame(MovementType::Opening, $opening->getType());
        self::assertSame(['0.000', '125.500', '125.500'], [$opening->getQuantityBefore(), $opening->getChange(), $opening->getQuantityAfter()]);
        self::assertSame('depocu', $opening->getUser()->getUsername());
        self::assertCount(3, $this->movements(), 'Açılış miktarı 0 olsa da hareket yazılır');
    }

    public function testChangeKeepsHistoryAndBlocksNegativeStock(): void
    {
        $clerk = $this->makeUser('depocu', User::ROLE_DEPO);
        $item = $this->makeStockItem($this->makeCategory(unit: Unit::Kilogram), 'DKP', '10', $clerk);

        $this->service()->change($item, MovementType::Out, '-3,25', $clerk, 'Şasi için');
        self::assertSame('6.750', $item->getQuantity());

        try {
            $this->service()->change($item, MovementType::Out, '-7', $clerk);
            self::fail('Stok eksiye düşmemeli');
        } catch (\InvalidArgumentException $e) {
            self::assertStringContainsString('Stok yetersiz: mevcut 6,75 kg', $e->getMessage());
        }

        $this->em->clear();
        self::assertSame('6.750', $this->reload($item)->getQuantity());
        $last = $this->movements()[1];
        self::assertSame(['-3.250', '10.000', '6.750', 'Şasi için'], [$last->getChange(), $last->getQuantityBefore(), $last->getQuantityAfter(), $last->getNote()]);
        self::assertCount(2, $this->movements());
    }

    public function testRejectedChangeKeepsEntityManagerUsable(): void
    {
        $clerk = $this->makeUser('depocu', User::ROLE_DEPO);
        $item = $this->makeStockItem($this->makeCategory(unit: Unit::Kilogram), 'DKP', '5', $clerk);

        try {
            $this->service()->change($item, MovementType::Out, '-6', $clerk);
            self::fail('Stok yetersiz olmalı');
        } catch (\InvalidArgumentException) {
        }

        self::assertTrue($this->em->isOpen(), 'Reddedilen işlem EntityManager\'ı kapatmamalı');
        self::assertSame('5.000', $item->getQuantity(), 'Bellekteki miktar değişmemeli');
        $this->service()->change($item, MovementType::Out, '-2', $clerk);
        self::assertSame('3.000', $this->reload($item)->getQuantity());
        self::assertCount(2, $this->movements());
    }

    public function testQuantityCannotExceedColumnSize(): void
    {
        $clerk = $this->makeUser('depocu', User::ROLE_DEPO);
        $item = $this->makeStockItem($this->makeCategory(unit: Unit::Kilogram), 'DKP', '99999999999', $clerk);

        $this->expectExceptionMessage('Miktar çok büyük');
        $this->service()->change($item, MovementType::In, '1', $clerk);
    }

    public function testInvalidQuantities(): void
    {
        $clerk = $this->makeUser('depocu', User::ROLE_DEPO);
        $category = $this->makeCategory();

        foreach (['abc' => 'Geçerli bir miktar', '-1' => 'negatif', '2,5' => 'küsuratlı'] as $input => $message) {
            try {
                $this->makeStockItem($category, 'Cıvata', (string) $input, $clerk);
                self::fail($input.' kabul edilmemeli');
            } catch (\InvalidArgumentException $e) {
                self::assertStringContainsString($message, $e->getMessage());
            }
        }

        $this->expectException(\InvalidArgumentException::class);
        $item = $this->makeStockItem($category, 'Cıvata', '1', $clerk);
        $this->service()->change($item, MovementType::Opening, '1', $clerk);
    }
}
