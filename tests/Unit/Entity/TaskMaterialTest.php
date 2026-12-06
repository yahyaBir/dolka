<?php

namespace App\Tests\Unit\Entity;

use App\Entity\Category;
use App\Entity\Project;
use App\Entity\StockItem;
use App\Entity\SubTask;
use App\Entity\Task;
use App\Entity\TaskMaterial;
use App\Entity\User;
use PHPUnit\Framework\TestCase;

final class TaskMaterialTest extends TestCase
{
    private User $user;
    private SubTask $subTask;
    private TaskMaterial $material;

    protected function setUp(): void
    {
        $this->user = (new User())->setUsername('depo')->setFullName('Depo');
        $task = new Task(new Project($this->user), $this->user);
        $this->subTask = new SubTask($task);
        $item = new StockItem(new Category('Sac', 'SAC'), $this->user);
        $this->material = new TaskMaterial($task, $item, $this->subTask, '10.000', $this->user, new \DateTimeImmutable('2026-12-06 10:00'));
    }

    public function testNewMaterialIsPendingAndEditable(): void
    {
        self::assertFalse($this->material->isConsumed());
        self::assertTrue($this->material->isEditable());
        self::assertNull($this->material->getUsedQuantity());
        self::assertSame('10.000', $this->material->getPlannedQuantity());
        self::assertTrue($this->material->getTask()->getMaterials()->contains($this->material));
    }

    public function testConsumedMaterialIsNotEditable(): void
    {
        $at = new \DateTimeImmutable('2026-12-06 12:00');
        $this->material->markConsumed('12.5', $this->user, $at);

        self::assertTrue($this->material->isConsumed());
        self::assertFalse($this->material->isEditable());
        self::assertSame('12.500', $this->material->getUsedQuantity());
        self::assertSame($at, $this->material->getConsumedAt());
        self::assertSame($this->user, $this->material->getConsumedBy());
    }

    public function testMarkReturnedMakesItPendingAgain(): void
    {
        $this->material->markConsumed('4', $this->user, new \DateTimeImmutable());
        $this->material->markReturned();

        self::assertFalse($this->material->isConsumed());
        self::assertTrue($this->material->isEditable());
        self::assertNull($this->material->getConsumedAt());
        self::assertNull($this->material->getConsumedBy());
    }

    public function testMaterialOfDoneOrCancelledSubTaskIsNotEditable(): void
    {
        $this->subTask->setMarking('done');
        self::assertFalse($this->material->isEditable());

        $this->subTask->setMarking('cancelled');
        self::assertFalse($this->material->isEditable());

        $this->subTask->setMarking('review');
        self::assertTrue($this->material->isEditable());
    }
}
