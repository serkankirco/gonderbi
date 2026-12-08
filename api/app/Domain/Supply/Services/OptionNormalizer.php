<?php

namespace App\Domain\Supply\Services;

use App\Domain\Supply\Models\AttributeMap;

/**
 * Varyant seçeneklerini (renk, beden...) tek yazıma indirir.
 * Önce admin eşlemesi (attribute_maps, ham değer üzerinden), yoksa otomatik temizlik.
 */
class OptionNormalizer
{
    /** @param  array<string,array<string,string>>  $maps  [anahtar][ham değer] => hedef değer */
    public function __construct(private readonly array $maps = []) {}

    public static function forSupplier(int $supplierId): self
    {
        $maps = [];
        AttributeMap::where('supplier_id', $supplierId)->whereNotNull('target_value')->where('target_value', '!=', '')
            ->get(['source_key', 'source_value', 'target_value'])
            ->each(function (AttributeMap $m) use (&$maps) {
                $maps[$m->source_key][(string) $m->source_value] = $m->target_value;
            });

        return new self($maps);
    }

    /** @param  array<string,mixed>  $options  @return array<string,string> */
    public function normalize(array $options): array
    {
        $out = [];
        foreach ($options as $key => $value) {
            $value = trim((string) $value);
            if ($value === '') {
                continue;
            }
            $out[$key] = $this->maps[$key][$value] ?? self::auto((string) $key, $value);
        }

        return $out;
    }

    public static function auto(string $key, string $value): string
    {
        $v = trim(preg_replace('/\s+/u', ' ', $value));

        if ($key === 'beden') {
            $v = self::upper($v);
            $v = preg_replace('#\s*(/|-)\s*#u', '/', $v);
            $v = preg_replace_callback('/(?<![A-Z0-9])(X{2,5})L\b/', fn ($m) => strlen($m[1]).'XL', $v);

            return $v === 'STANDART' ? 'Standart' : $v;
        }

        // Hepsi büyük ya da hepsi küçük yazılmışsa düzgün harfe çevir ("SİYAH" → "Siyah"). Kısa kodlar (RZ) kalır.
        $letters = preg_replace('/[^\p{L}]/u', '', $v);
        if (mb_strlen($letters) > 2 && ($v === self::upper($v) || $v === self::lower($v))) {
            return self::title($v);
        }

        return $v;
    }

    private static function upper(string $s): string
    {
        return mb_strtoupper(strtr($s, ['i' => 'İ', 'ı' => 'I']));
    }

    private static function lower(string $s): string
    {
        return mb_strtolower(strtr($s, ['I' => 'ı', 'İ' => 'i']));
    }

    private static function title(string $s): string
    {
        return preg_replace_callback(
            '/(^|[\s\-\/(])(\p{L})/u',
            fn ($m) => $m[1].self::upper($m[2]),
            self::lower($s),
        );
    }
}
