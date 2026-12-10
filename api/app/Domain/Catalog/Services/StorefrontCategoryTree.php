<?php

namespace App\Domain\Catalog\Services;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\ProductImage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Vitrin kategori ağacı: yalnız aktif ve altında (kendisi ya da alt dalında) aktif ürün olan dallar.
 * Görsel: dalın (alt dallar dahil) stoklu ve görseli işlenmiş en yeni ürününün kapağı.
 */
class StorefrontCategoryTree
{
    /** @return list<array{id:int,name:string,slug:string,url:string,image:?string,children:list<array>}> */
    public function tree(): array
    {
        $categories = Category::where('is_active', true)->orderBy('position')->orderBy('name')->get(['id', 'parent_id', 'name', 'slug', 'path']);
        $activeIds = $categories->pluck('id')->flip();

        $withProducts = DB::table('products')->where('status', ProductStatus::Active->value)
            ->whereNotNull('category_id')->distinct()->pluck('category_id')->flip();
        $covers = $this->covers();

        // Ürünü/görseli olan kategorinin bütün atalarını işaretle
        $visible = [];
        $image = [];
        foreach ($categories as $c) {
            $lineage = array_map('intval', explode('/', $c->path));
            if (isset($withProducts[$c->id])) {
                foreach ($lineage as $id) {
                    $visible[$id] = true;
                }
            }
            if (isset($covers[$c->id])) {
                foreach ($lineage as $id) {
                    $image[$id] ??= $covers[$c->id];
                }
            }
        }

        $byParent = $categories->filter(fn ($c) => isset($visible[$c->id])
            // pasif bir ata altında kalan dal görünmez
            && collect(explode('/', $c->path))->every(fn ($id) => isset($activeIds[(int) $id])))
            ->groupBy(fn ($c) => $c->parent_id ?? 0);

        $build = function (int $parentId) use (&$build, $byParent, $image): array {
            return ($byParent[$parentId] ?? collect())->map(fn (Category $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'slug' => $c->slug,
                'url' => $c->urlPath(),
                'image' => $image[$c->id] ?? null,
                'children' => $build($c->id),
            ])->values()->all();
        };

        return $build(0);
    }

    /** @return array<int,string> category_id => kapak URL'si (thumb) */
    private function covers(): array
    {
        $rows = DB::table('products')
            ->join('product_images', 'product_images.product_id', '=', 'products.id')
            ->where('products.status', ProductStatus::Active->value)
            ->whereNotNull('products.category_id')
            ->where('product_images.status', ProductImage::DONE)
            ->whereExists(fn ($q) => $q->from('product_variants')->whereColumn('product_variants.product_id', 'products.id')
                ->where('product_variants.is_active', true)->where('product_variants.stock_cached', '>', 0))
            ->orderBy('products.category_id')->orderByDesc('products.id')->orderBy('product_images.position')
            ->selectRaw('distinct on (products.category_id) products.category_id, product_images.checksum')
            ->get();

        $disk = Storage::disk(config('images.disk'));

        return $rows->mapWithKeys(fn ($r) => [(int) $r->category_id => $disk->url(ProductImage::pathFor($r->checksum, 'thumb'))])->all();
    }
}
