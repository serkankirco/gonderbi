<?php

namespace Tests\Unit\Import;

use App\Domain\Import\Support\Gtin;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class GtinTest extends TestCase
{
    public static function cases(): array
    {
        return [
            'ean13 geçerli' => ['8690000000012', true],
            'ean13 checksum yanlış' => ['8690000000013', false],
            'ean8 geçerli' => ['96385074', true],
            'upc12 geçerli' => ['036000291452', true],
            'tedarikçi iç kodu' => ['HS4047040576', false],
            'tümü aynı rakam' => ['0000000000000', false],
            'kısa' => ['12345', false],
            'boş' => ['', false],
        ];
    }

    #[DataProvider('cases')]
    public function test_validation(string $value, bool $valid): void
    {
        $this->assertSame($valid, Gtin::isValid($value));
        $this->assertSame($valid ? $value : null, Gtin::normalize($value));
    }
}
