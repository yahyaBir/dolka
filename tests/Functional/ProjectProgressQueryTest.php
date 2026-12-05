<?php

namespace App\Tests\Functional;

use App\Entity\User;
use App\Enum\WorkStatus;
use App\Repository\ProjectRepository;
use App\Tests\Support\DatabaseTestCase;

/** Liste sayfasının toplu ilerleme sorgusu, Project::getProgress ile aynı sonucu vermeli. */
final class ProjectProgressQueryTest extends DatabaseTestCase
{
    public function testProgressForMatchesEntityCalculation(): void
    {
        $admin = $this->makeUser('patron', User::ROLE_ADMIN);
        $half = $this->makeProject($admin, 'Yarı');
        $empty = $this->makeProject($admin, 'Boş');
        $third = $this->makeProject($admin, 'Üçte bir');

        $t = $this->makeTask($half);
        $this->makeSubTask($t, status: WorkStatus::Done);
        $this->makeSubTask($t, status: WorkStatus::Review);
        $this->makeSubTask($t, status: WorkStatus::Cancelled);

        $a = $this->makeTask($third);
        $b = $this->makeTask($third);
        $this->makeSubTask($a, status: WorkStatus::Done);
        $this->makeSubTask($a, status: WorkStatus::Todo);
        $this->makeSubTask($b, status: WorkStatus::OnHold);

        $projects = [$half, $empty, $third];
        $expected = [];
        foreach ($projects as $p) {
            $expected[$p->getId()] = $p->getProgress();
        }
        self::assertSame([50, 0, 33], array_values($expected));

        $this->em->clear();
        $repo = static::getContainer()->get(ProjectRepository::class);
        self::assertSame($expected, $repo->progressFor($projects));
        self::assertSame([], $repo->progressFor([]));
    }

    public function testFindOneWithTreeLoadsTasksInOrder(): void
    {
        $admin = $this->makeUser('patron', User::ROLE_ADMIN);
        $worker = $this->makeUser('usta');
        $project = $this->makeProject($admin);
        $first = $this->makeTask($project, 'Birinci');
        $this->makeTask($project, 'İkinci');
        $this->makeSubTask($first, $worker, 'B')->setPosition(9);
        $this->makeSubTask($first, $worker, 'A')->setPosition(1);
        $this->em->flush();
        $this->em->clear();

        $loaded = static::getContainer()->get(ProjectRepository::class)->findOneWithTree($project->getCode());
        self::assertNotNull($loaded);
        self::assertTrue($loaded->getTasks()->isInitialized(), 'Görevler aynı sorguda gelir');
        self::assertSame(['Birinci', 'İkinci'], $loaded->getTasks()->map(static fn ($t) => $t->getTitle())->toArray());
        self::assertSame(['A', 'B'], $loaded->getTasks()->first()->getSubTasks()->map(static fn ($s) => $s->getTitle())->getValues());
        self::assertNull(static::getContainer()->get(ProjectRepository::class)->findOneWithTree('PRJ-1999-001'));
    }
}
