<?php

namespace App\Util;

/**
 * Ondalıklı miktarlar (stok, fiyat, ölçü) string olarak ve bcmath ile işlenir: float yuvarlama hatası olmaz.
 * Veritabanındaki biçim "1234.500"; ekrandaki biçim "1.234,5".
 */
final class Quantity
{
    public const SCALE = 3;

    /** Kullanıcı girdisini ("1.234,5", "12,50", "3") "1234.500" biçimine çevirir; geçersizse null. */
    public static function parse(string|int|float|null $input, int $scale = self::SCALE): ?string
    {
        if (null === $input) {
            return null;
        }
        $s = str_replace([' ', "\u{00A0}"], '', trim((string) $input));
        if ('' === $s) {
            return null;
        }
        // Hem virgül hem nokta varsa son gelen ondalık ayırıcıdır, diğeri binlik.
        if (str_contains($s, ',') && str_contains($s, '.')) {
            $s = strrpos($s, ',') > strrpos($s, '.') ? str_replace('.', '', $s) : str_replace(',', '', $s);
        }
        $s = str_replace(',', '.', $s);
        if (!preg_match('/^-?\d+(\.\d+)?$/', $s)) {
            return null;
        }

        return bcadd($s, '0', $scale);
    }

    /**
     * Kullanıcının yazdığı sayı (Türkçe biçim). parse()'tan farkları:
     * - Virgülsüz "1.500" / "12.000.000" binlik ayırıcı sayılır (bin beş yüz), "0.125" ve "1.5" ondalık kalır.
     * - $scale'den fazla ondalık hane sessizce kesilmez, geçersiz sayılır (null).
     * Saklanan değerleri ("2.500" = 2,5) yeniden okumak için parse() kullanılır.
     */
    public static function fromInput(string|int|float|null $input, int $scale = self::SCALE): ?string
    {
        if (null === $input || is_int($input) || is_float($input)) {
            return self::parse($input, $scale);
        }
        $s = str_replace([' ', "\u{00A0}"], '', trim($input));
        if (!str_contains($s, ',') && preg_match('/^-?[1-9]\d{0,2}(\.\d{3})+$/', $s)) {
            $s = str_replace('.', '', $s);
        }
        $parsed = self::parse($s, $scale);
        if (null === $parsed) {
            return null;
        }
        // Kesilen hane varsa (12,999 → 12,99) reddet.
        $full = self::parse($s, 20);

        return 0 === bccomp($full, $parsed, 20) ? $parsed : null;
    }

    /** "1234.500" → "1.234,5"; "20.000" → "20". Sayı olmayan eski değer olduğu gibi gösterilir. */
    public static function format(?string $value, int $maxDecimals = self::SCALE): string
    {
        if (null === $value || '' === $value) {
            return '';
        }
        if (!is_numeric($value)) {
            return $value; // örn. alan türü metinden sayıya çevrilmeden önce yazılmış değer
        }
        $value = bcadd($value, '0', $maxDecimals);
        $negative = str_starts_with($value, '-');
        [$int, $dec] = array_pad(explode('.', ltrim($value, '-')), 2, '');
        $dec = rtrim($dec, '0');
        $int = number_format((float) $int, 0, ',', '.');
        if ('0' === $int && '' === $dec) {
            $negative = false;
        }

        return ($negative ? '-' : '').$int.('' !== $dec ? ','.$dec : '');
    }

    public static function isWhole(string $value): bool
    {
        return 0 === bccomp($value, bcadd($value, '0', 0), self::SCALE);
    }
}
