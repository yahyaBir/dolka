<?php

namespace App\Util;

/** Türkçe harf kurallarına uygun büyük/küçük harf işlemleri (I→ı, İ→i). */
final class TurkishText
{
    /** Türkçe harfleri ASCII karşılığına çevirir: "Şaft Çeliği" → "Saft Celigi". */
    public static function toAscii(string $s): string
    {
        return strtr($s, [
            'ç' => 'c', 'Ç' => 'C', 'ğ' => 'g', 'Ğ' => 'G', 'ı' => 'i', 'İ' => 'I',
            'ö' => 'o', 'Ö' => 'O', 'ş' => 's', 'Ş' => 'S', 'ü' => 'u', 'Ü' => 'U',
        ]);
    }

    public static function lower(string $s): string
    {
        return mb_strtolower(strtr($s, ['I' => 'ı', 'İ' => 'i']));
    }

    /**
     * Benzerlik karşılaştırması için: boşlukları sadeleştirir, küçük harfe çevirir ve ı/i'yi eşitler
     * (İngilizce adlar büyük harfle yazıldığında "LINE" → "lıne" olmasın). "Rotary  LINE " → "rotary line"
     */
    public static function normalize(string $s): string
    {
        return strtr(self::lower((string) preg_replace('/\s+/u', ' ', trim($s))), ['ı' => 'i']);
    }
}
