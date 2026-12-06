<?php

namespace App\Tests\Functional\Stock;

use App\Entity\StockCount;
use App\Entity\StockMovement;
use App\Entity\User;
use App\Enum\CountStatus;
use App\Enum\MovementType;
use App\Enum\Unit;
use App\Service\StockCountService;
use App\Service\StockService;
use App\Tests\Support\DatabaseTestCase;

final class StockCountServiceTest extends DatabaseTestCase
{
    private function service(): StockCountService
    {
        return static::getContainer()->get(StockCountService::class);
    }

    /** @return array<string, int> kod => satır id */
    private function lineIds(StockCount $count): array
    {
        $ids = [];
        foreach ($count->getLines() as $line) {
            $ids[$line->getItem()->getCode()] = $line->getId();
        }

        return $ids;
    }

    public function testOpenTakesActiveCardsInScope(): void
    {
        $clerk = $this->makeUser('depocu', User::ROLE_DEPO);
        $sac = $this->makeCategory('Sac', 'SAC');
        $mil = $this->makeCategory('Mil', 'MIL');
        $this->makeStockItem($sac, 'A', '1', $clerk);
        $this->makeStockItem($sac, 'B', '1', $clerk, static fn ($i) => $i->setActive(false));
        $this->makeStockItem($mil, 'C', '1', $clerk);

        self::assertSame(['SAC-0001'], array_keys($this->lineIds($this->service()->open($clerk, $sac))));
        self::assertSame(['MIL-0001', 'SAC-0001'], array_keys($this->lineIds($this->service()->open($clerk))));

        $this->expectExceptionMessage('sayılacak aktif stok kartı yok');
        $this->service()->open($clerk, $this->makeCategory('Boş', 'BOS'));
    }

    public function testCompleteAppliesDifferencesAndKeepsLaterMovements(): void
    {
        $clerk = $this->makeUser('depocu', User::ROLE_DEPO);
        $category = $this->makeCategory(unit: Unit::Kilogram);
        $a = $this->makeStockItem($category, 'A', '10', $clerk);
        $b = $this->makeStockItem($category, 'B', '5', $clerk);
        $c = $this->makeStockItem($category, 'C', '7', $clerk);
        $count = $this->service()->open($clerk, $category, 'Yıl sonu');
        $ids = $this->lineIds($count);

        $errors = $this->service()->record($count, [$ids['SAC-0001'] => '8,5', $ids['SAC-0002'] => '5', $ids['SAC-0003'] => 'abc'], $clerk);
        self::assertSame([$ids['SAC-0003'] => 'Geçerli bir miktar yazın.'], $errors);
        self::assertSame(2, $count->countedLines());
        self::assertSame(1, $count->differenceLines());

        // Sayımdan sonra A'ya 4 kg giriş: onayda korunmalı (8,5 + 4).
        static::getContainer()->get(StockService::class)->change($a, MovementType::In, '4', $clerk);

        self::assertSame(1, $this->service()->complete($count, $clerk));
        self::assertSame(CountStatus::Completed, $count->getStatus());
        self::assertSame('12.500', $this->reload($a)->getQuantity());
        self::assertSame('5.000', $this->reload($b)->getQuantity());
        self::assertSame('7.000', $this->reload($c)->getQuantity(), 'Sayılmayan karta dokunulmaz');

        $last = $this->em->getRepository(StockMovement::class)->findOneBy([], ['id' => 'DESC']);
        self::assertSame([MovementType::Count, '-1.500', 'Sayım #'.$count->getId()], [$last->getType(), $last->getChange(), $last->getNote()]);
    }

    public function testClosedCountCannotChange(): void
    {
        $clerk = $this->makeUser('depocu', User::ROLE_DEPO);
        $this->makeStockItem($category = $this->makeCategory(), 'A', '1', $clerk);
        $count = $this->service()->open($clerk, $category);

        try {
            $this->service()->complete($count, $clerk);
            self::fail('Sayılmamış sayım onaylanmamalı');
        } catch (\InvalidArgumentException $e) {
            self::assertStringContainsString('hiçbir kart sayılmadı', $e->getMessage());
        }

        $this->service()->cancel($count, $clerk);
        $count = $this->reload($count);
        self::assertSame(CountStatus::Cancelled, $count->getStatus());
        $this->expectExceptionMessage('Bu sayım kapanmış');
        $this->service()->record($count, [], $clerk);
    }

    public function testFailedCompletionRollsBackEverything(): void
    {
        $clerk = $this->makeUser('depocu', User::ROLE_DEPO);
        $category = $this->makeCategory(unit: Unit::Kilogram);
        $a = $this->makeStockItem($category, 'A', '10', $clerk);
        $b = $this->makeStockItem($category, 'B', '10', $clerk);
        $count = $this->service()->open($clerk, $category);
        $ids = $this->lineIds($count);
        $this->service()->record($count, [$ids['SAC-0001'] => '12', $ids['SAC-0002'] => '0'], $clerk);

        // B sayıldıktan sonra 6 kg çıktı: fark (−10) artık uygulanamaz.
        static::getContainer()->get(StockService::class)->change($b, MovementType::Out, '-6', $clerk);

        try {
            $this->service()->complete($count, $clerk);
            self::fail('Onay başarısız olmalı');
        } catch (\InvalidArgumentException $e) {
            self::assertStringContainsString('SAC-0002: Stok yetersiz', $e->getMessage());
        }
        self::assertTrue($count->isOpen());
        self::assertSame('10.000', $a->getQuantity(), 'A için yazılan fark geri alındı');

        // Aynı EntityManager ile düzeltip tekrar denemek çalışmalı (geri alınan hareket bellekte kalmamalı).
        $this->service()->record($count, [$ids['SAC-0002'] => '4'], $clerk);
        self::assertSame(1, $this->service()->complete($count, $clerk));
        self::assertSame('12.000', $this->reload($a)->getQuantity());
        self::assertSame('4.000', $this->reload($b)->getQuantity());
    }

    public function testCountClosedByAnotherRequestIsNotAppliedTwice(): void
    {
        $clerk = $this->makeUser('depocu', User::ROLE_DEPO);
        $category = $this->makeCategory();
        $a = $this->makeStockItem($category, 'A', '10', $clerk);
        $count = $this->service()->open($clerk, $category);
        $this->service()->record($count, [$this->lineIds($count)['SAC-0001'] => '7'], $clerk);

        // Bellekte açık görünen sayım, başka bir istekte (çift dokunma) onaylanıp kapandı.
        $this->em->getConnection()->executeStatement("UPDATE stock_count SET status = 'completed' WHERE id = ?", [$count->getId()]);
        self::assertTrue($count->isOpen());

        foreach (['complete', 'cancel'] as $action) {
            try {
                $this->service()->$action($count, $clerk);
                self::fail($action.' kapalı sayımda çalışmamalı');
            } catch (\InvalidArgumentException $e) {
                self::assertStringContainsString('Bu sayım kapanmış', $e->getMessage());
            }
        }
        self::assertSame('10.000', $this->reload($a)->getQuantity(), 'Fark ikinci kez işlenmedi');
    }

    public function testStalePageDoesNotEraseAnotherCountersLines(): void
    {
        $clerk = $this->makeUser('depocu', User::ROLE_DEPO);
        $category = $this->makeCategory();
        $this->makeStockItem($category, 'A', '10', $clerk);
        $this->makeStockItem($category, 'B', '5', $clerk);
        $count = $this->service()->open($clerk, $category);
        $ids = $this->lineIds($count);
        $blank = [$ids['SAC-0001'] => '', $ids['SAC-0002'] => ''];

        // Telefon 1 B'yi sayar; telefon 2 sayfayı daha önce açmıştı, yalnızca A'yı yazar.
        $this->service()->record($count, [$ids['SAC-0001'] => '', $ids['SAC-0002'] => '6'], $clerk, $blank);
        $this->service()->record($count, [$ids['SAC-0001'] => '9', $ids['SAC-0002'] => ''], $clerk, $blank);

        $lines = $this->lineIds($count);
        $counted = [];
        foreach ($this->reload($count)->getLines() as $line) {
            $counted[$line->getItem()->getCode()] = $line->getCountedQuantity();
        }
        self::assertSame(['SAC-0001' => '9.000', 'SAC-0002' => '6.000'], $counted);
        self::assertCount(2, $lines);
    }

    public function testCountedQuantityHasAnUpperBound(): void
    {
        $clerk = $this->makeUser('depocu', User::ROLE_DEPO);
        $this->makeStockItem($category = $this->makeCategory(), 'A', '1', $clerk);
        $count = $this->service()->open($clerk, $category);
        $id = $this->lineIds($count)['SAC-0001'];

        self::assertSame([$id => 'Miktar çok büyük.'], $this->service()->record($count, [$id => '999999999999999'], $clerk));
        self::assertSame(0, $count->countedLines());
    }
}
