<?php

namespace App\Domain\Supply\Services;

use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Supply\Models\CategoryMap;
use App\Domain\Supply\Models\SupplierOffer;
use Illuminate\Support\Facades\DB;

/**
 * Eşleşme onayı. Onaylanan kategori, bu tedarikçi kategorisinden gelen ürünlere anında yazılır
 * (kategorisi boş olan ya da eski eşleşmenin kategorisinde duran ürünler; elle değiştirilmiş olan ezilmez).
 */
class CategoryMapService
{
    /** @return int kategorisi güncellenen ürün sayısı */
    public function confirm(CategoryMap $map, ?int $categoryId, ?int $userId): int
    {
        return DB::transaction(function () use ($map, $categoryId, $userId) {
            $old = $map->category_id;

            $map->fill([
                'category_id' => $categoryId,
                'confirmed_by' => $categoryId ? $userId : null,
                'confirmed_at' => $categoryId ? now() : null,
            ])->save();

            return $categoryId ? $this->apply($map->id, $categoryId, $old) : 0;
        });
    }

    /** AI önerisini kabul et; öneri yeni yolsa kategoriler açılır. */
    public function acceptSuggestion(CategoryMap $map, ?int $userId): int
    {
        if (! $map->hasSuggestion()) {
            return 0;
        }

        return DB::transaction(function () use ($map, $userId) {
            $categoryId = $map->suggested_category_id
                ?? Category::findOrCreatePath($map->suggested_path)->id;

            return $this->confirm($map, $categoryId, $userId);
        });
    }

    private function apply(int $mapId, int $categoryId, ?int $oldCategoryId): int
    {
        $productIds = ProductVariant::select('product_id')->whereIn(
            'id',
            SupplierOffer::select('variant_id')->where('category_map_id', $mapId)->whereNotNull('variant_id'),
        );

        $replaceOld = $oldCategoryId !== null && $oldCategoryId !== $categoryId;

        $affected = Product::whereIn('id', $productIds)
            ->where(fn ($q) => $q->whereNull('category_id')
                ->when($replaceOld, fn ($q) => $q->orWhere('category_id', $oldCategoryId)))
            ->pluck('id');

        if ($affected->isNotEmpty()) {
            Product::whereIn('id', $affected)->update(['category_id' => $categoryId]);
            Product::whereIn('id', $affected)->searchable(); // toplu update model olayı tetiklemez
        }

        return $affected->count();
    }
}
