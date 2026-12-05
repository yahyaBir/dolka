<?php

namespace App\Tests\Functional;

use App\Entity\Project;
use App\Entity\SubTask;
use App\Entity\User;
use App\Enum\ProjectStatus;
use App\Enum\WorkStatus;
use App\Repository\ProjectRepository;
use App\Repository\SubTaskRepository;
use App\Tests\Support\DatabaseTestCase;

/** "Gecikmiş" sorgularının gün sınırı: termini bugün olan gecikmiş sayılmaz. */
final class OverdueQueryTest extends DatabaseTestCase
{
    public function testDueTodayIsNotOverdueButYesterdayIs(): void
    {
        $today = new \DateTimeImmutable('2026-12-05');
        $admin = $this->makeUser('patron', User::ROLE_ADMIN);

        $dueToday = $this->makeProject($admin, 'Bugün')->setDueDate($today);
        $late = $this->makeProject($admin, 'Dün')->setDueDate($today->modify('-1 day'));
        $doneLate = $this->makeProject($admin, 'Bitti', ProjectStatus::Completed)->setDueDate($today->modify('-3 days'));

        $task = $this->makeTask($late);
        $this->makeSubTask($task, title: 'Bugün iş')->setDueDate($today);
        $this->makeSubTask($task, title: 'Geç iş')->setDueDate($today->modify('-1 day'));
        $this->makeSubTask($task, title: 'Bitmiş geç iş', status: WorkStatus::Done)->setDueDate($today->modify('-1 day'));
        $this->em->flush();
        $this->em->clear();

        $projects = static::getContainer()->get(ProjectRepository::class)->findOverdue($today);
        self::assertSame(['Dün'], array_map(static fn (Project $p) => $p->getName(), $projects));

        $subs = static::getContainer()->get(SubTaskRepository::class)->findOverdue($today);
        self::assertSame(['Geç iş'], array_map(static fn (SubTask $s) => $s->getTitle(), $subs));

        unset($dueToday, $doneLate);
    }

    public function testWorkOfClosedProjectsIsHidden(): void
    {
        $today = new \DateTimeImmutable('2026-12-05');
        $admin = $this->makeUser('patron', User::ROLE_ADMIN);
        $worker = $this->makeUser('usta');

        $open = $this->makeTask($this->makeProject($admin, 'Açık', ProjectStatus::InProduction));
        $cancelled = $this->makeTask($this->makeProject($admin, 'İptal', ProjectStatus::Cancelled));
        foreach (['Açık' => $open, 'İptal' => $cancelled] as $name => $task) {
            $this->makeSubTask($task, $worker, $name.' iş')->setDueDate($today->modify('-1 day'));
            $this->makeSubTask($task, $worker, $name.' kontrol', WorkStatus::Review);
        }
        $this->em->flush();
        $this->em->clear();

        $repo = static::getContainer()->get(SubTaskRepository::class);
        $titles = static fn (array $subs) => array_map(static fn (SubTask $s) => $s->getTitle(), $subs);

        self::assertSame(['Açık iş', 'Açık kontrol'], $titles($repo->findOpenForAssignee($this->reload($worker))));
        self::assertSame(['Açık kontrol'], $titles($repo->findInReview()));
        self::assertSame(['Açık iş'], $titles($repo->findOverdue($today)));
    }
}
