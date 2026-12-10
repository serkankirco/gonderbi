<?php

namespace App\Domain\Catalog\Search;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Meilisearch olmayan ortamlar (test, yerel) için veritabanı araması.
 * Davranış Meili sürümüyle aynı: yalnız aktif ürün, aynı filtre/sıralama/facet şekli.
 */
class DatabaseProductSearch implements ProductSearch
{
    private const PRICE_MIN = '(select min(pv.price) from product_variants pv where pv.product_id = products.id and pv.is_active)';

    public function search(SearchQuery $query): SearchResult
    {
        $base = $this->filtered($query);
        $total = (clone $base)->count();

        $products = $this->sorted(clone $base, $query)
            ->with(['brand:id,name', 'category:id,name,slug,path', 'variants', 'productImages'])
            ->forPage($query->page, $query->perPage)
            ->get();

        return new SearchResult($products, $this->facets($base), $total, $query->page, $query->perPage);
    }

    private function filtered(SearchQuery $q): Builder
    {
        $query = Product::query()->where('products.status', ProductStatus::Active);

        if ($q->q !== null) {
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q->q).'%';
            $query->where(fn ($w) => $w->where('products.title', 'ilike', $like)
                ->orWhere('products.model_code', $q->q)
                ->orWhere('products.gtin', $q->q));
        }

        if ($q->categoryId !== null) {
            $cat = Category::find($q->categoryId);
            $query->whereIn('products.category_id', $cat
                ? Category::select('id')->where('path', $cat->path)->orWhere('path', 'like', "{$cat->path}/%")
                : [0]);
        }

        if ($q->brandIds !== []) {
            $query->whereIn('products.brand_id', $q->brandIds);
        }

        foreach (['renk' => $q->colors, 'beden' => $q->sizes] as $key => $values) {
            if ($values !== []) {
                $query->whereHas('variants', fn ($v) => $v->where('is_active', true)->whereIn("options->{$key}", $values));
            }
        }

        if ($q->priceMin !== null) {
            $query->whereRaw(self::PRICE_MIN.' >= ?', [$q->priceMin]);
        }
        if ($q->priceMax !== null) {
            $query->whereRaw(self::PRICE_MIN.' <= ?', [$q->priceMax]);
        }

        if ($q->inStock) {
            $query->whereHas('variants', fn ($v) => $v->where('is_active', true)->where('stock_cached', '>', 0));
        }

        return $query;
    }

    private function sorted(Builder $query, SearchQuery $q): Builder
    {
        return match ($q->sort) {
            'price_asc' => $query->orderByRaw(self::PRICE_MIN.' asc nulls last')->orderBy('products.id'),
            'price_desc' => $query->orderByRaw(self::PRICE_MIN.' desc nulls last')->orderBy('products.id'),
            default => $query->orderByDesc('products.created_at')->orderByDesc('products.id'),
        };
    }

    private function facets(Builder $base): array
    {
        $ids = (clone $base)->select('products.id');

        $brands = DB::table('products')->join('brands', 'brands.id', '=', 'products.brand_id')
            ->whereIn('products.id', $ids)
            ->groupBy('brands.id', 'brands.name')
            ->orderByDesc(DB::raw('count(*)'))->orderBy('brands.name')
            ->get(['brands.id', 'brands.name', DB::raw('count(*) as count')])
            ->map(fn ($r) => ['id' => (int) $r->id, 'name' => $r->name, 'count' => (int) $r->count])->all();

        $option = fn (string $key) => DB::table('product_variants')
            ->whereIn('product_id', $ids)->where('is_active', true)
            ->whereRaw("options->>? is not null and options->>? <> ''", [$key, $key])
            ->groupBy('value')
            ->orderByDesc(DB::raw('count(distinct product_id)'))->orderBy('value')
            ->get([DB::raw('options->>\''.$key.'\' as value'), DB::raw('count(distinct product_id) as count')])
            ->map(fn ($r) => ['value' => $r->value, 'count' => (int) $r->count])->all();

        $price = DB::query()->fromSub((clone $base)->selectRaw(self::PRICE_MIN.' as p'), 't')
            ->selectRaw('min(p) as min, max(p) as max')->first();

        return [
            'brands' => $brands,
            'colors' => $option('renk'),
            'sizes' => $option('beden'),
            'price' => [
                'min' => $price?->min !== null ? number_format((float) $price->min, 2, '.', '') : null,
                'max' => $price?->max !== null ? number_format((float) $price->max, 2, '.', '') : null,
            ],
        ];
    }
}
