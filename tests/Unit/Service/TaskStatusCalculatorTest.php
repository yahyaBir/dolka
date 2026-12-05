<?php

namespace App\Tests\Unit\Service;

use App\Enum\WorkStatus as S;
use App\Service\TaskStatusCalculator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TaskStatusCalculatorTest extends TestCase
{
    /** @param list<S> $subStatuses */
    #[DataProvider('cases')]
    public function testCalculate(array $subStatuses, S $expected): void
    {
        self::assertSame($expected, TaskStatusCalculator::calculate($subStatuses));
    }

    public static function cases(): iterable
    {
        yield 'alt görev yok' => [[], S::Todo];
        yield 'hepsi yapılacak' => [[S::Todo, S::Todo], S::Todo];
        yield 'biri başladı' => [[S::Todo, S::InProgress], S::InProgress];
        yield 'hepsi bitti' => [[S::Done, S::Done], S::Done];
        yield 'bitti + iptal' => [[S::Done, S::Cancelled], S::Done];
        yield 'hepsi iptal' => [[S::Cancelled, S::Cancelled], S::Cancelled];
        yield 'yapılacak + iptal' => [[S::Todo, S::Cancelled], S::Todo];
        yield 'bir kısmı bitti, kalanı yapılacak' => [[S::Done, S::Todo], S::InProgress];
        yield 'kalanların hepsi kontrolde' => [[S::Done, S::Review, S::Review], S::Review];
        yield 'hepsi kontrolde' => [[S::Review], S::Review];
        yield 'kalanların hepsi beklemede' => [[S::Done, S::OnHold], S::OnHold];
        yield 'beklemede + yapılacak' => [[S::OnHold, S::Todo], S::InProgress];
        yield 'kontrol + beklemede' => [[S::Review, S::OnHold], S::InProgress];
        yield 'devam eden her şeyi ezer' => [[S::OnHold, S::Review, S::InProgress], S::InProgress];
    }
}
