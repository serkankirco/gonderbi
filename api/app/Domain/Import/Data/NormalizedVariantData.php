<?php

namespace App\Domain\Import\Data;

use Spatie\LaravelData\Data;

class NormalizedVariantData extends Data
{
    /**
     * @param  array<string,string>  $options  ör. ['renk' => 'Siyah', 'beden' => 'M']
     */
    public function __construct(
        public string $supplierSku,
        public ?string $gtin,              // yalnızca geçerli GTIN (checksum'lı)
        public ?string $supplierBarcode,   // tedarikçinin ham barkodu
        public array $options,
        public int $stock,
        public string $costPrice,          // KDV dahil, "123.45"
    ) {}
}
