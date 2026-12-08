<?php

namespace App\Domain\Supply\Ai;

/** Tek bir tedarikçi kategorisi için öneri: mevcut kategori ya da açılacak yeni yol. */
final readonly class CategorySuggestion
{
    public function __construct(
        public int $mapId,
        public ?int $categoryId,
        public ?string $newPath,
        public float $confidence,
        public string $reason,
    ) {}
}
