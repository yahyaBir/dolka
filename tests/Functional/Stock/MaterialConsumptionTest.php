<?php

namespace App\Tests\Functional\Stock;

use App\Entity\StockMovement;
use App\Entity\SubTask;
use App\Entity\TaskMaterial;
use App\Entity\User;
use App\Enum\MovementType;
use App\Enum\Unit;
use App\Enum\WorkStatus;
use App\Exception\InsufficientStockException;
use App\Service\StockService;
use App\Tests\Support\DatabaseTestCase;
use Doctrine\ORM\OptimisticLockException;

/** Görev malzemelerinin stoktan düşülmesi ve iadesi (StockService). */
final class MaterialConsumptionTest extends DatabaseTestCase
{
    private User $admin;
    private SubTask $subTask;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->makeUser('yonetici', User::ROLE_ADMIN);
        $task = $this->makeTask($this->makeProject($this->admin), 'Şasi imalatı');
        $this->subTask = $this->makeSubTask($task, null, 'Gövde kaynağı', WorkStatus::Review);
    }

    private function service(): StockService
    {
        return static::getContainer()->get(StockService::class);
    }

    private function movementCount(): int
    {
        return $this->em->getRepository(StockMovement::class)->count([]);
    }

    public function testConsumptionDeductsEachMaterialAndLinksMovementToSubTask(): void
    {
        $sac = $this->makeCategory('Sac', 'SAC', [], Unit::Kilogram);
        $a = $this->makeStockItem($sac, 'DKP 2mm', '10', $this->admin);
        $b = $this->makeStockItem($sac, 'DKP 3mm', '5', $this->admin);
        $ma = $this->makeMaterial($this->subTask, $a, '4');
        $mb = $this->makeMaterial($this->subTask, $b, '5');

        $this->service()->consumeMaterials($this->subTask, [$ma->getId() => '4', $mb->getId() => '5'], $this->admin);

        self::assertSame('6.000', $this->reload($a)->getQuantity());
        self::assertSame('0.000', $this->reload($b)->getQuantity());
        $movements = $this->em->getRepository(StockMovement::class)->findBy(['type' => MovementType::Consumption], ['id' => 'ASC']);
        self::assertCount(2, $movements);
        self::assertSame('-4.000', $movements[0]->getChange());
        self::assertSame($this->subTask->getId(), $movements[0]->getSubTask()?->getId());
        self::assertStringContainsString('Gövde kaynağı', (string) $movements[0]->getNote());
        $material = $this->em->getRepository(TaskMaterial::class)->find($ma->getId());
        self::assertTrue($material->isConsumed());
        self::assertSame('4.000', $material->getUsedQuantity());
        self::assertSame($this->admin->getId(), $material->getConsumedBy()?->getId());
    }

    public function testZeroUsedWritesNoMovementButMarksConsumed(): void
    {
        $item = $this->makeStockItem($this->makeCategory(), 'Civata', '10', $this->admin);
        $m = $this->makeMaterial($this->subTask, $item, '3');
        $before = $this->movementCount();

        $this->service()->consumeMaterials($this->subTask, [$m->getId() => '0'], $this->admin);

        self::assertSame($before, $this->movementCount());
        self::assertSame('10.000', $this->reload($item)->getQuantity());
        self::assertSame('0.000', $this->reload($m)->getUsedQuantity());
    }

    public function testAnyShortageChangesNothing(): void
    {
        $cat = $this->makeCategory();
        $enough = $this->makeStockItem($cat, 'Somun', '10', $this->admin);
        $short = $this->makeStockItem($cat, 'Rulman', '2', $this->admin);
        $m1 = $this->makeMaterial($this->subTask, $enough, '5');
        $m2 = $this->makeMaterial($this->subTask, $short, '3');
        $before = $this->movementCount();

        try {
            $this->service()->consumeMaterials($this->subTask, [$m1->getId() => '5', $m2->getId() => '3'], $this->admin);
            self::fail('Yetersiz stokta tüketim reddedilmeliydi.');
        } catch (InsufficientStockException $e) {
            self::assertCount(1, $e->getShortages());
            self::assertSame($m2->getId(), $e->getShortages()[0]['material']->getId());
            self::assertSame('2.000', $e->getShortages()[0]['available']);
            self::assertSame('3.000', $e->getShortages()[0]['needed']);
            self::assertStringContainsString('Rulman', $e->getMessage());
        }

        self::assertTrue($this->em->isOpen());
        self::assertSame($before, $this->movementCount());
        self::assertSame('10.000', $this->reload($enough)->getQuantity());
        self::assertSame('2.000', $this->reload($short)->getQuantity());
        self::assertFalse($this->reload($m1)->isConsumed());
        self::assertFalse($this->reload($m2)->isConsumed());
    }

    public function testMaterialChangedBySomeoneElseCannotBeOverwritten(): void
    {
        $item = $this->makeStockItem($this->makeCategory(), 'Civata', '10', $this->admin);
        $m = $this->makeMaterial($this->subTask, $item, '3');

        // Başka bir istek aynı satırı bu arada güncelledi (sürüm arttı).
        $this->em->getConnection()->executeStatement('UPDATE task_material SET planned_quantity = 4, version = version + 1 WHERE id = ?', [$m->getId()]);

        $m->setPlannedQuantity('5');
        $this->expectException(OptimisticLockException::class);
        $this->em->flush();
    }

    public function testReturnRestoresStockAndMakesMaterialsPending(): void
    {
        $item = $this->makeStockItem($this->makeCategory('Sac', 'SAC', [], Unit::Kilogram), 'DKP 2mm', '20', $this->admin);
        $m = $this->makeMaterial($this->subTask, $item, '10');
        $this->service()->consumeMaterials($this->subTask, [$m->getId() => '12.5'], $this->admin);
        self::assertSame('7.500', $this->reload($item)->getQuantity());

        $subTask = $this->reload($this->subTask);
        $this->service()->returnMaterials($subTask, $this->em->find(User::class, $this->admin->getId()));

        self::assertSame('20.000', $this->reload($item)->getQuantity());
        self::assertFalse($this->reload($m)->isConsumed());
        $returns = $this->em->getRepository(StockMovement::class)->findBy(['type' => MovementType::Return]);
        self::assertCount(1, $returns);
        self::assertSame('12.500', $returns[0]->getChange());
        self::assertSame($this->subTask->getId(), $returns[0]->getSubTask()?->getId());
    }
}
