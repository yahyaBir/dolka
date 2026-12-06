<?php

namespace App\Tests\Unit\Enum;

use App\Enum\Department;
use PHPUnit\Framework\TestCase;

final class DepartmentTest extends TestCase
{
    public function testEveryDepartmentHasNonEmptyUniqueLabel(): void
    {
        $labels = array_map(static fn (Department $d) => $d->label(), Department::cases());

        self::assertNotContains('', $labels);
        self::assertSame($labels, array_unique($labels));
    }

    public function testStoredValuesAreStable(): void
    {
        // Bu değerler veritabanına yazılır; değiştirilirse eski kayıtlar okunamaz hale gelir.
        self::assertSame(
            ['design', 'machining', 'welding', 'assembly', 'electrical', 'testing', 'warehouse', 'management'],
            array_map(static fn (Department $d) => $d->value, Department::cases()),
        );
    }
}
