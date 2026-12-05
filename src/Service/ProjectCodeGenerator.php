<?php

namespace App\Service;

use App\Entity\Project;
use App\Repository\ProjectRepository;
use Psr\Clock\ClockInterface;

/** Yeni projeye yıl bazlı sıra numarası verir: PRJ-2026-001, PRJ-2026-002… Her yıl 1'den başlar. */
final class ProjectCodeGenerator
{
    public function __construct(
        private readonly ProjectRepository $projects,
        private readonly ClockInterface $clock,
    ) {
    }

    public function assign(Project $project): void
    {
        $year = (int) $this->clock->now()->format('Y');
        $project->assignCode($year, $this->projects->maxSequenceForYear($year) + 1);
    }
}
