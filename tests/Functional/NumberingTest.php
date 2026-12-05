<?php

namespace App\Tests\Functional;

use App\Entity\Project;
use App\Entity\User;
use App\Service\ProjectCodeGenerator;
use App\Service\SequenceGenerator;
use App\Tests\Support\DatabaseTestCase;
use Symfony\Component\Clock\MockClock;

/** Proje kodları ve görev numaraları: atomik sayaçla, yıl/proje bazında. */
final class NumberingTest extends DatabaseTestCase
{
    private function sequence(): SequenceGenerator
    {
        return static::getContainer()->get(SequenceGenerator::class);
    }

    public function testSequenceIncrementsPerName(): void
    {
        $seq = $this->sequence();
        self::assertSame([1, 2, 3], [$seq->next('a'), $seq->next('a'), $seq->next('a')]);
        self::assertSame(1, $seq->next('b'), 'Her sayaç bağımsız başlar');
        self::assertSame(4, $seq->next('a'));
    }

    public function testProjectCodesRestartEachYear(): void
    {
        $seq = $this->sequence();
        $codes = static fn (string $now) => new ProjectCodeGenerator($seq, new MockClock($now));
        $admin = $this->makeUser('patron', User::ROLE_ADMIN);

        $generated = [];
        foreach (['2026-03-01', '2026-11-30', '2027-01-01'] as $date) {
            $p = new Project($admin);
            $codes($date)->assign($p);
            $generated[] = $p->getCode();
        }

        self::assertSame(['PRJ-2026-001', 'PRJ-2026-002', 'PRJ-2027-001'], $generated);
    }

    public function testTasksAreNumberedPerProjectOnPersist(): void
    {
        $admin = $this->makeUser('patron', User::ROLE_ADMIN);
        $a = $this->makeProject($admin, 'A');
        $b = $this->makeProject($admin, 'B');

        $a1 = $this->makeTask($a);
        $a2 = $this->makeTask($a);
        $b1 = $this->makeTask($b);

        self::assertSame([1, 2, 1], [$a1->getNumber(), $a2->getNumber(), $b1->getNumber()]);
        self::assertSame($a->getCode().' #2', $a2->getKey());
        self::assertSame(2, $this->reload($a2)->getNumber(), 'Veritabanına yazıldı');
    }
}
