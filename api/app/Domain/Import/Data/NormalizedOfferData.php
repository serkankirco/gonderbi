<?php

namespace App\Domain\Import\Data;

use Spatie\LaravelData\Data;

/**
 * Tedarikçiden bağımsız tek ürün temsili. Her zaman en az 1 varyant içerir.
 */
class NormalizedOfferData extends Data
{
    /**
     * @param  list<string>  $images
     * @param  list<NormalizedVariantData>  $variants
     * @param  array<string,mixed>  $attributes
     */
    public function __construct(
        public string $parentSku,
        public string $title,
        public ?string $description,
        public ?string $brand,
        public ?string $categoryPath,      // "A > B > C" (normalize edilmiş ayraç)
        public string $currency,
        public string $vatRate,
        public ?string $modelCode,
        public ?string $gtin,
        public array $images,
        public array $variants,
        public array $attributes = [],
    ) {}
}
