<?php

namespace App\Domain\Catalog\Images;

use App\Domain\Catalog\Jobs\DownloadProductImage;
use App\Domain\Catalog\Models\Product;

/**
 * products.images (tedarikçi URL listesi) ile product_images satırlarını eşitler.
 * Yeni URL → pending + indirme işi; listeden çıkan → silinir; sıra değişirse position güncellenir.
 */
class ProductImageSync
{
    /** @return int kuyruğa atılan indirme sayısı */
    public function sync(Product $product): int
    {
        $urls = array_values(array_unique(array_filter(
            array_map(fn ($u) => is_string($u) ? trim($u) : '', $product->images ?? []),
            fn ($u) => preg_match('#^https?://#i', $u),
        )));

        $existing = $product->productImages()->get()->keyBy('source_hash');
        $wanted = [];
        $queued = [];

        foreach ($urls as $pos => $url) {
            $hash = sha1($url);
            $wanted[$hash] = true;
            $img = $existing->get($hash);

            if ($img === null) {
                $img = $product->productImages()->create([
                    'source_url' => $url, 'source_hash' => $hash, 'position' => $pos,
                ]);
                $queued[] = $img->id;
            } elseif ($img->position !== $pos) {
                $img->update(['position' => $pos]);
            }
        }

        $stale = $existing->keys()->reject(fn ($h) => isset($wanted[$h]));
        if ($stale->isNotEmpty()) {
            // Dosya silinmez: aynı checksum başka üründe kullanılıyor olabilir (dedupe)
            $product->productImages()->whereIn('source_hash', $stale)->delete();
        }

        foreach ($queued as $id) {
            DownloadProductImage::dispatch($id)->afterCommit();
        }

        return count($queued);
    }
}
