<?php

namespace App\Domain\Catalog\Services;

use App\Domain\Catalog\Enums\ContentSource;
use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;

/** Yayına alma kuralları: kategori + satılabilir varyant + özgün metin (CLAUDE.md §5.5, §10). */
class ProductPublisher
{
    /** @return list<string> engeller (boşsa yayınlanabilir) */
    public function blockers(Product $product): array
    {
        $out = [];
        if ($product->category_id === null) {
            $out[] = 'kategori yok';
        }
        if (! $product->variants()->where('is_active', true)->whereNotNull('price')->exists()) {
            $out[] = 'satılabilir varyant yok';
        }
        if ($product->content_source === ContentSource::Supplier) {
            $out[] = 'tedarikçi metni (AI ya da elle yeniden yazılmalı)';
        }

        return $out;
    }

    public function publish(Product $product): bool
    {
        if ($this->blockers($product) !== []) {
            return false;
        }
        $product->update(['status' => ProductStatus::Active]);

        return true;
    }

    public function setStatus(Product $product, ProductStatus $status): bool
    {
        if ($status === ProductStatus::Active) {
            return $this->publish($product);
        }
        $product->update(['status' => $status]);

        return true;
    }
}
