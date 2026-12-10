<?php

namespace App\Http\Api\V1;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Services\StorefrontCategoryTree;
use App\Http\Api\V1\Resources\ProductCardResource;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    private const RAIL = 12;

    public function __invoke(Request $request, StorefrontCategoryTree $tree): JsonResponse
    {
        $base = fn () => Product::query()
            ->where('status', ProductStatus::Active)
            ->with(['brand:id,name', 'category:id,name,slug,path', 'variants', 'productImages'])
            ->latest('id')->limit(self::RAIL);
        $inStock = fn ($v) => $v->where('is_active', true)->where('stock_cached', '>', 0);

        $sections = collect([
            ['key' => 'new', 'title' => 'Yeni gelenler', 'products' => $base()->whereHas('variants', $inStock)->get()],
            ['key' => 'deals', 'title' => 'İndirimdekiler', 'products' => $base()
                ->whereHas('variants', fn ($v) => $inStock($v)->whereColumn('compare_at_price', '>', 'price'))->get()],
        ])->filter(fn ($s) => $s['products']->isNotEmpty())
            ->map(fn ($s) => [...$s, 'products' => ProductCardResource::collection($s['products'])->resolve($request)])
            ->values();

        return response()->json([
            'categories' => array_map(fn ($c) => array_diff_key($c, ['children' => 1]), $tree->tree()),
            'sections' => $sections,
        ])->header('Cache-Control', 'public, s-maxage=60');
    }
}
