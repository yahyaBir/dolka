<?php

namespace App\Tests\Unit\Entity;

use App\Entity\Project;
use App\Entity\SubTask;
use App\Entity\Task;
use App\Entity\User;
use App\Enum\ProjectStatus;
use PHPUnit\Framework\TestCase;

final class ProjectTaskTest extends TestCase
{
    private function project(): Project
    {
        return (new Project(new User()))->setName('Rotary Line');
    }

    private function sub(Task $task, string $status): SubTask
    {
        $s = (new SubTask($task))->setTitle('İş');
        $s->setMarking($status);

        return $s;
    }

    public function testCodeFormatAndAssignOnce(): void
    {
        $p = $this->project();
        $p->assignCode(2026, 3);
        self::assertSame('PRJ-2026-003', $p->getCode());
        self::assertSame('PRJ-2027-120', Project::formatCode(2027, 120));

        $this->expectException(\LogicException::class);
        $p->assignCode(2026, 4);
    }

    public function testTaskNumberIsAssignedOnceAndUsedInKey(): void
    {
        $p = $this->project();
        $p->assignCode(2026, 1);
        $task = new Task($p, new User());
        self::assertNull($task->getNumber(), 'Numara kayıt sırasında verilir');
        self::assertCount(1, $p->getTasks());

        $task->assignNumber(2);
        self::assertSame('PRJ-2026-001 #2', $task->getKey());

        $this->expectException(\LogicException::class);
        $task->assignNumber(3);
    }

    public function testSubTasksGetIncreasingPositions(): void
    {
        $task = new Task($this->project(), new User());
        $a = new SubTask($task);
        $b = new SubTask($task);
        $b->setPosition(10);
        $c = new SubTask($task);

        self::assertSame([1, 10, 11], [$a->getPosition(), $b->getPosition(), $c->getPosition()]);
        self::assertSame('todo', $a->getMarking());
    }

    public function testProgressIgnoresCancelledSubTasks(): void
    {
        $p = $this->project();
        self::assertSame(0, $p->getProgress(), 'Alt görev yokken %0');

        $t = new Task($p, new User());
        $this->sub($t, 'done');
        $this->sub($t, 'in_progress');
        $this->sub($t, 'todo');
        $this->sub($t, 'cancelled');

        self::assertSame(33, $p->getProgress());
        self::assertSame(['done' => 1, 'total' => 3], $t->getSubTaskCounts());
    }

    public function testOverdue(): void
    {
        $today = new \DateTimeImmutable('2026-12-05');
        $p = $this->project()->setDueDate(new \DateTimeImmutable('2026-12-04'));
        self::assertTrue($p->isOverdue($today));

        $p->setStatus(ProjectStatus::Completed);
        self::assertFalse($p->isOverdue($today), 'Tamamlanan proje gecikmiş sayılmaz');

        $p->setStatus(ProjectStatus::InProduction)->setDueDate(new \DateTimeImmutable('2026-12-05'));
        self::assertFalse($p->isOverdue($today), 'Termin günü henüz gecikme değil');

        $sub = $this->sub(new Task($p, new User()), 'in_progress')->setDueDate(new \DateTimeImmutable('2026-12-01'));
        self::assertTrue($sub->isOverdue($today));
        $sub->setMarking('done');
        self::assertFalse($sub->isOverdue($today));
    }

    public function testIsAssignedToComparesById(): void
    {
        $sub = new SubTask(new Task($this->project(), new User()));
        self::assertFalse($sub->isAssignedTo(new User()), 'Atanmamış alt görev');
        self::assertFalse($sub->isAssignedTo(null));

        $u = new User();
        (new \ReflectionProperty(User::class, 'id'))->setValue($u, 7);
        $same = new User();
        (new \ReflectionProperty(User::class, 'id'))->setValue($same, 7);
        $other = new User();
        (new \ReflectionProperty(User::class, 'id'))->setValue($other, 8);

        $sub->setAssignee($u);
        self::assertTrue($sub->isAssignedTo($same));
        self::assertFalse($sub->isAssignedTo($other));
    }

    public function testEstimatedHoursStoredAsDecimal(): void
    {
        $sub = new SubTask(new Task($this->project(), new User()));
        $sub->setEstimatedHours(2.5);
        self::assertSame(2.5, $sub->getEstimatedHours());
        $sub->setEstimatedHours(null);
        self::assertNull($sub->getEstimatedHours());
    }

    public function testStartedAtIsKeptOnSecondStart(): void
    {
        $sub = new SubTask(new Task($this->project(), new User()));
        $first = new \DateTimeImmutable('2026-12-01 08:00');
        $sub->markStarted($first);
        $sub->markStarted(new \DateTimeImmutable('2026-12-02 08:00'));
        self::assertEquals($first, $sub->getStartedAt());
    }
}
