<?php

namespace App\Domain\Import\Support;

/**
 * GTIN-8/12/13/14 doğrulama. Tedarikçi "barkod" alanına iç kod koyabiliyor
 * (ör. HS4047040576); geçersizse eşleştirmede KULLANILMAZ.
 */
final class Gtin
{
    public static function normalize(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $digits = preg_replace('/\s+/', '', $value);

        return self::isValid($digits) ? $digits : null;
    }

    public static function isValid(?string $value): bool
    {
        if ($value === null || ! preg_match('/^(\d{8}|\d{12}|\d{13}|\d{14})$/', $value)) {
            return false;
        }

        // Hepsi aynı rakamsa (00000000) geçersiz say
        if (count(array_unique(str_split($value))) === 1) {
            return false;
        }

        $digits = array_map('intval', str_split($value));
        $check = array_pop($digits);
        $sum = 0;
        foreach (array_reverse($digits) as $i => $d) {
            $sum += $d * ($i % 2 === 0 ? 3 : 1);
        }

        return (10 - ($sum % 10)) % 10 === $check;
    }
}
