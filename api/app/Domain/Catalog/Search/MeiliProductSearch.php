<?php

namespace App\Domain\Catalog\Search;

use App\Domain\Catalog\Models\Brand;
use App\Domain\Catalog\Models\Product;
use Meilisearch\Client;

/** Üretim araması: filtre/sıralama/facet Meilisearch'te, kartlar DB'den (sıra korunur). */
class MeiliProductSearch implements ProductSearch
{
    public function __construct(private readonly Client $client) {}

    public function search(SearchQuery $query): SearchResult
    {
        $sort = match ($query->sort) {
            'price_asc' => ['price_min:asc'],
            'price_desc' => ['price_min:desc'],
            'newest' => ['created_at:desc'],
            default => $query->q === null ? ['created_at:desc'] : [],
        };

        $res = $this->client->index((new Product)->searchableAs())->search($query->q ?? '', [
            'filter' => self::filter($query),
            'facets' => ['brand_id', 'colors', 'sizes', 'price_min'],
            'sort' => $sort,
            'page' => $query->page,
            'hitsPerPage' => $query->perPage,
            'attributesToRetrieve' => ['id'],
        ]);

        $ids = array_map(fn ($h) => (int) $h['id'], $res->getHits());
        $products = Product::whereIn('id', $ids)
            ->with(['brand:id,name', 'category:id,name,slug,path', 'variants', 'productImages'])
            ->get()->sortBy(fn (Product $p) => array_search($p->id, $ids, true))->values();

        return new SearchResult($products, $this->facets($res->getFacetDistribution(), $res->getFacetStats()), (int) $res->getTotalHits(), $query->page, $query->perPage);
    }

    /** @return list<string> Meili filtre ifadeleri (AND). Metin değerleri json_encode ile tırnaklanır. */
    public static function filter(SearchQuery $q): array
    {
        $list = fn (array $values) => '['.implode(',', array_map(
            fn ($v) => is_int($v) ? (string) $v : json_encode($v, JSON_UNESCAPED_UNICODE),
            $values,
        )).']';

        $f = ['status = "active"'];
        if ($q->categoryId !== null) {
            $f[] = "category_ids = {$q->categoryId}";
        }
        if ($q->brandIds !== []) {
            $f[] = 'brand_id IN '.$list($q->brandIds);
        }
        if ($q->colors !== []) {
            $f[] = 'colors IN '.$list($q->colors);
        }
        if ($q->sizes !== []) {
            $f[] = 'sizes IN '.$list($q->sizes);
        }
        if ($q->priceMin !== null) {
            $f[] = "price_min >= {$q->priceMin}";
        }
        if ($q->priceMax !== null) {
            $f[] = "price_min <= {$q->priceMax}";
        }
        if ($q->inStock) {
            $f[] = 'in_stock = true';
        }

        return $f;
    }

    private function facets(array $dist, array $stats): array
    {
        // brand_id ve brand ayrı dağılım döner; isimler aynı sayıda ürüne denk gelir → DB'den isim eşle
        $brandCounts = $dist['brand_id'] ?? [];
        arsort($brandCounts);
        $names = Brand::whereIn('id', array_keys($brandCounts))->pluck('name', 'id');
        $brands = [];
        foreach ($brandCounts as $id => $count) {
            if (isset($names[$id])) {
                $brands[] = ['id' => (int) $id, 'name' => $names[$id], 'count' => (int) $count];
            }
        }

        $values = function (array $d) {
            arsort($d);

            return array_map(fn ($v, $c) => ['value' => (string) $v, 'count' => (int) $c], array_keys($d), $d);
        };
        $money = fn ($v) => $v === null ? null : number_format((float) $v, 2, '.', '');

        return [
            'brands' => $brands,
            'colors' => $values($dist['colors'] ?? []),
            'sizes' => $values($dist['sizes'] ?? []),
            'price' => ['min' => $money($stats['price_min']['min'] ?? null), 'max' => $money($stats['price_min']['max'] ?? null)],
        ];
    }
}
