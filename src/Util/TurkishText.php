<?php

namespace App\Util;

/** Türkçe harf kurallarına uygun büyük/küçük harf işlemleri (I→ı, İ→i). */
final class TurkishText
{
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
