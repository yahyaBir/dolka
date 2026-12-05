<?php

namespace App\Tests\Unit\Service;

use App\Entity\Project;
use App\Entity\User;
use App\Repository\ProjectRepository;
use App\Service\ProjectCodeGenerator;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class ProjectCodeGeneratorTest extends TestCase
{
    public function testUsesNextSequenceOfCurrentYear(): void
    {
        $repo = $this->createMock(ProjectRepository::class);
        $repo->expects(self::once())->method('maxSequenceForYear')->with(2026)->willReturn(7);

        $project = new Project(new User());
        (new ProjectCodeGenerator($repo, new MockClock('2026-03-10')))->assign($project);

        self::assertSame('PRJ-2026-008', $project->getCode());
    }

    public function testFirstProjectOfYearStartsAtOne(): void
    {
        $repo = $this->createStub(ProjectRepository::class);
        $repo->method('maxSequenceForYear')->willReturn(0);

        $project = new Project(new User());
        (new ProjectCodeGenerator($repo, new MockClock('2027-01-01 00:00:01')))->assign($project);

        self::assertSame('PRJ-2027-001', $project->getCode());
    }
}
