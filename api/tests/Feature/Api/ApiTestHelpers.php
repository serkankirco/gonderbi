<?php

namespace Tests\Feature\Api;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Brand;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use Illuminate\Support\Str;

trait ApiTestHelpers
{
    /**
     * @param  list<array{price?:float|string,stock?:int,options?:array,compare?:float|string|null,active?:bool}>  $variants
     */
    protected function makeProduct(string $title, array $attrs = [], array $variants = [['price' => 100, 'stock' => 10]]): Product
    {
        $p = Product::create(array_merge([
            'title' => $title,
            'status' => ProductStatus::Active,
            'description' => '<p>'.$title.' açıklama</p>',
        ], $attrs));

        foreach ($variants as $i => $v) {
            $p->variants()->create([
                'sku' => 'GB'.$p->id.'-'.$i,
                'options' => $v['options'] ?? [],
                'price' => $v['price'] ?? 100,
                'compare_at_price' => $v['compare'] ?? null,
                'stock_cached' => $v['stock'] ?? 10,
                'is_active' => $v['active'] ?? true,
            ]);
        }

        return $p->fresh();
    }

    protected function brand(string $name): Brand
    {
        return Brand::firstOrCreate(['slug' => Str::slug($name)], ['name' => $name]);
    }

    protected function category(string $path): Category
    {
        return Category::findOrCreatePath($path);
    }
}
