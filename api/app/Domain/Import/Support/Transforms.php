<?php

namespace App\Domain\Import\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

/**
 * Mapping'deki "transforms" adımları. Saf fonksiyonlar.
 */
final class Transforms
{
    /**
     * @param  list<string|array<string,mixed>>  $steps
     */
    public static function apply(?string $value, array $steps): ?string
    {
        foreach ($steps as $step) {
            if ($value === null) {
                return null;
            }

            [$name, $arg] = is_array($step) ? [array_key_first($step), reset($step)] : [$step, null];

            $value = match ($name) {
                'trim' => trim($value),
                'decimal' => self::decimal($value, false),
                'decimal_tr' => self::decimal($value, true),
                'html_decode' => self::htmlDecode($value),
                'strip_regex' => preg_replace((string) $arg, '', $value),
                'upper' => mb_strtoupper($value),
                default => throw new InvalidArgumentException("Bilinmeyen transform: {$name}"),
            };

            $value = $value === '' ? null : $value;
        }

        return $value;
    }

    /** "1.249,50" (tr) | "1249.50" → "1249.50". Geçersizse null. */
    public static function decimal(string $value, bool $turkish): ?string
    {
        $v = preg_replace('/[^\d.,\-]/', '', $value);
        if ($v === '' || $v === '-') {
            return null;
        }

        if ($turkish) {
            $v = str_replace('.', '', $v);
            $v = str_replace(',', '.', $v);
        } elseif (substr_count($v, ',') === 1 && ! str_contains($v, '.')) {
            $v = str_replace(',', '.', $v);  // "12,5" tolere et
        } else {
            $v = str_replace(',', '', $v);
        }

        if (! is_numeric($v)) {
            return null;
        }

        return (string) BigDecimal::of($v)->toScale(2, RoundingMode::HalfUp);
    }

    /**
     * Çift encode edilmiş HTML'i çöz (&amp;#305; → ı), &nbsp; temizle.
     */
    public static function htmlDecode(string $value): string
    {
        for ($i = 0; $i < 3; $i++) {
            $decoded = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if ($decoded === $value) {
                break;
            }
            $value = $decoded;
        }

        $value = str_replace("\u{00A0}", ' ', $value);

        return trim(preg_replace('/<p>\s*<\/p>/u', '', $value));
    }

    /** Seçenek anahtarı: "BEDEN" / "Beden" → "beden", "Renk" → "renk" */
    public static function optionKey(string $name): string
    {
        $name = strtr(trim($name), ['I' => 'ı', 'İ' => 'i']);

        return mb_strtolower($name, 'UTF-8');
    }
}
