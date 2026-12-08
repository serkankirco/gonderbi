<?php

namespace App\Domain\Catalog\Services;

use App\Domain\Catalog\Enums\ContentSource;
use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use Illuminate\Support\Str;

/** AI taslağının onayı/reddi. Onaylanan metin ürüne yazılır, sonraki importlar ezmez (content_source = ai). */
class ContentRewriteService
{
    public function apply(Product $product): bool
    {
        $r = $product->rewrite;
        if ($product->rewrite_status !== 'ready' || ! is_array($r) || blank($r['title'] ?? null)) {
            return false;
        }

        $product->fill([
            'title' => $r['title'],
            'description' => $r['description'],
            'seo_title' => $r['seo_title'] ?: null,
            'seo_description' => $r['seo_description'] ?: null,
            'content_source' => ContentSource::Ai,
        ]);
        // Yayındaki ürünün adresi değişmez (SEO); taslakta yeni başlıktan slug
        if ($product->status === ProductStatus::Draft) {
            $product->slug = Str::slug($r['title']);
        }
        $product->rewrite_status = 'applied';
        $product->save();

        return true;
    }

    public function reject(Product $product): void
    {
        $product->forceFill(['rewrite_status' => 'rejected'])->saveQuietly();
    }
}
