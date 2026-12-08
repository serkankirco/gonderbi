<?php

namespace Tests\Unit\Supply;

use App\Domain\Supply\Services\OptionNormalizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class OptionNormalizerTest extends TestCase
{
    public static function cases(): array
    {
        return [
            ['renk', 'SİYAH', 'Siyah'],
            ['renk', 'ÇOK RENKLİ', 'Çok Renkli'],
            ['renk', 'KIRMIZI', 'Kırmızı'],
            ['renk', 'pembe', 'Pembe'],
            ['renk', 'SİYAH-GRİ', 'Siyah-Gri'],
            ['renk', 'Rose Gold', 'Rose Gold'],
            ['renk', 'GÜL Kurusu', 'GÜL Kurusu'], // karışık yazım: dokunulmaz, admin eşler
            ['renk', 'RZ', 'RZ'],
            ['renk', '  Açık   Mavi ', 'Açık Mavi'],
            ['beden', 'L - XL', 'L/XL'],
            ['beden', 'XXL', '2XL'],
            ['beden', 'xxxl', '3XL'],
            ['beden', 's/m', 'S/M'],
            ['beden', '2XL/3XL', '2XL/3XL'],
            ['beden', '85B', '85B'],
        ];
    }

    #[DataProvider('cases')]
    public function test_auto(string $key, string $in, string $out): void
    {
        $this->assertSame($out, OptionNormalizer::auto($key, $in));
    }

    public function test_manual_map_wins_over_auto(): void
    {
        $n = new OptionNormalizer(['renk' => ['Şeffaf 2' => 'Şeffaf']]);
        $this->assertSame(['renk' => 'Şeffaf', 'beden' => '2XL'], $n->normalize(['renk' => 'Şeffaf 2', 'beden' => 'XXL', 'x' => ' ']));
    }
}
