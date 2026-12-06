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

    public function testNormalizeCollapsesWhitespace(): void
    {
        self::assertSame('rotary line', TurkishText::normalize("  Rotary \t LINE "));
        self::assertSame(TurkishText::normalize('İnline Dolum'), TurkishText::normalize('INLINE DOLUM'));
    }
}
