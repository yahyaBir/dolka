<?php

namespace App\Tests\Unit\Util;

use App\Util\TurkishText;
use PHPUnit\Framework\TestCase;

final class TurkishTextTest extends TestCase
{
    public function testLowerFollowsTurkishRules(): void
    {
        self::assertSame('ıspanak', TurkishText::lower('ISPANAK'));
        self::assertSame('istanbul', TurkishText::lower('İSTANBUL'));
        self::assertSame('şasi çözüm', TurkishText::lower('ŞASİ ÇÖZÜM'));
    }

    public function testMatchesIgnoresTurkishCase(): void
    {
        self::assertTrue(TurkishText::matches('ışık', 'IŞIK SENSÖRÜ'));
        self::assertTrue(TurkishText::matches('IŞIK', 'Işık bariyeri'));
        self::assertTrue(TurkishText::matches('sensör', null, 'IŞIK SENSÖRÜ'));
        self::assertTrue(TurkishText::matches('İzmir', 'izmir pnömatik'));
        self::assertFalse(TurkishText::matches('valf', 'Silindir', null));
        self::assertTrue(TurkishText::matches('  ', 'herhangi'), 'Boş arama her şeyi bulur');
    }

    public function testNormalizeCollapsesWhitespace(): void
    {
        self::assertSame('rotary line', TurkishText::normalize("  Rotary \t LINE "));
        self::assertSame(TurkishText::normalize('İnline Dolum'), TurkishText::normalize('INLINE DOLUM'));
    }
}
