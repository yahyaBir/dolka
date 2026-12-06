<?php

namespace App\Tests\Unit\Util;

use App\Util\Quantity;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class QuantityTest extends TestCase
{
    /** @return iterable<string, array{mixed, ?string}> */
    public static function inputs(): iterable
    {
        yield 'tam sayı' => ['12', '12.000'];
        yield 'Türkçe ondalık' => ['3,5', '3.500'];
        yield 'nokta ondalık' => ['3.5', '3.500'];
        yield 'binlik nokta + ondalık virgül' => ['1.234,5', '1234.500'];
        yield 'binlik virgül + ondalık nokta' => ['1,234.5', '1234.500'];
        yield 'boşluklu' => [' 2 500 ', '2500.000'];
        yield 'negatif' => ['-4,25', '-4.250'];
        yield 'int' => [7, '7.000'];
        yield 'boş' => ['', null];
        yield 'null' => [null, null];
        yield 'harf' => ['12a', null];
        yield 'iki ayırıcı' => ['1,2,3', null];
    }

    #[DataProvider('inputs')]
    public function testParse(mixed $input, ?string $expected): void
    {
        self::assertSame($expected, Quantity::parse($input));
    }

    public function testFormat(): void
    {
        self::assertSame('1.234,5', Quantity::format('1234.500'));
        self::assertSame('20', Quantity::format('20.000'), 'Sondaki sıfırlar atılır, tam sayının sıfırları değil');
        self::assertSame('0,125', Quantity::format('0.125'));
        self::assertSame('-3', Quantity::format('-3.000'));
        self::assertSame('0', Quantity::format('-0.000'));
        self::assertSame('', Quantity::format(null));
    }

    /** @return iterable<string, array{string, int, ?string}> */
    public static function userInputs(): iterable
    {
        yield 'binlik nokta' => ['1.500', 3, '1500.000'];
        yield 'çok binlik' => ['12.000.000', 3, '12000000.000'];
        yield 'binlik + ondalık' => ['1.234,5', 3, '1234.500'];
        yield 'sıfırla başlayan ondalık' => ['0.125', 3, '0.125'];
        yield 'tek haneli ondalık' => ['1.5', 3, '1.500'];
        yield 'iki haneli ondalık' => ['12.50', 2, '12.50'];
        yield 'virgül ondalık' => ['2,5', 3, '2.500'];
        yield 'fiyatta fazla hane' => ['12,999', 2, null];
        yield 'miktarda fazla hane' => ['0,0004', 3, null];
        yield 'geçersiz' => ['abc', 3, null];
    }

    #[DataProvider('userInputs')]
    public function testFromInput(string $input, int $scale, ?string $expected): void
    {
        self::assertSame($expected, Quantity::fromInput($input, $scale));
    }

    public function testParseKeepsStoredFormat(): void
    {
        self::assertSame('1.500', Quantity::parse('1.500'), 'Saklanan "1.500" bir buçuktur');
    }

    public function testFormatShowsNonNumericValueAsIs(): void
    {
        self::assertSame('Paslanmaz 304', Quantity::format('Paslanmaz 304'));
    }

    public function testIsWhole(): void
    {
        self::assertTrue(Quantity::isWhole('12.000'));
        self::assertFalse(Quantity::isWhole('12.500'));
        self::assertTrue(Quantity::isWhole('-3.000'));
    }
}
