<?php

namespace App\Domain\Catalog\Search;

use App\Domain\Catalog\Models\Product;
use Illuminate\Support\Collection;

final class SearchResult
{
    /**
     * @param  Collection<int,Product>  $products
     * @param  array{brands:list<array{id:int,name:string,count:int}>,colors:list<array{value:string,count:int}>,sizes:list<array{value:string,count:int}>,price:array{min:?string,max:?string}}  $facets
     */
    public function __construct(
        public readonly Collection $products,
        public readonly array $facets,
        public readonly int $total,
        public readonly int $page,
        public readonly int $perPage,
    ) {}

    public function lastPage(): int
    {
        return max(1, (int) ceil($this->total / $this->perPage));
    }

    public static function emptyFacets(): array
    {
        return ['brands' => [], 'colors' => [], 'sizes' => [], 'price' => ['min' => null, 'max' => null]];
    }
}
