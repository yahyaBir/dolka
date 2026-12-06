<?php

namespace App\Tests\Unit\Enum;

use App\Enum\Priority;
use App\Enum\ProjectStatus;
use App\Enum\WorkStatus;
use PHPUnit\Framework\TestCase;

final class WorkEnumsTest extends TestCase
{
    public function testStoredValuesAreStable(): void
    {
        // Veritabanına yazılan değerler; değişirse eski kayıtlar okunamaz.
        self::assertSame(['todo', 'in_progress', 'on_hold', 'review', 'done', 'cancelled'], array_column(WorkStatus::cases(), 'value'));
        self::assertSame(['planning', 'in_production', 'on_hold', 'completed', 'cancelled'], array_column(ProjectStatus::cases(), 'value'));
        self::assertSame(['low', 'normal', 'high', 'urgent'], array_column(Priority::cases(), 'value'));
    }

    public function testWorkflowPlacesMatchWorkStatus(): void
    {
        $config = \Symfony\Component\Yaml\Yaml::parseFile(__DIR__.'/../../../config/packages/workflow.yaml');
        self::assertSame(array_column(WorkStatus::cases(), 'value'), $config['framework']['workflows']['subtask']['places']);
    }

    public function testOpenStates(): void
    {
        self::assertFalse(WorkStatus::Done->isOpen());
        self::assertFalse(WorkStatus::Cancelled->isOpen());
        self::assertTrue(WorkStatus::OnHold->isOpen());
        self::assertFalse(ProjectStatus::Completed->isOpen());
        self::assertTrue(ProjectStatus::Planning->isOpen());
    }

    public function testLabelsAndPriorityOrder(): void
    {
        foreach ([...WorkStatus::cases(), ...ProjectStatus::cases(), ...Priority::cases()] as $case) {
            self::assertNotSame('', $case->label());
        }
        self::assertGreaterThan(Priority::High->weight(), Priority::Urgent->weight());
        self::assertGreaterThan(Priority::Low->weight(), Priority::Normal->weight());
    }
}
