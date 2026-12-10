<?php

namespace App\Http\Api\V1;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Services\StorefrontCategoryTree;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SitemapController extends Controller
{
    private const PER_PAGE = 5000;

    public function products(Request $request): JsonResponse
    {
        $page = max(1, (int) $request->query('page', 1));
        $query = Product::where('status', ProductStatus::Active);
        $total = (clone $query)->count();

        $data = $query->with('category:id,slug')->orderBy('id')
            ->forPage($page, self::PER_PAGE)->get(['id', 'slug', 'category_id', 'updated_at'])
            ->map(fn (Product $p) => ['url' => $p->urlPath(), 'updated_at' => $p->updated_at?->toAtomString()]);

        return response()->json(['data' => $data, 'meta' => ['last_page' => max(1, (int) ceil($total / self::PER_PAGE))]])
            ->header('Cache-Control', 'public, s-maxage=3600');
    }

    public function categories(StorefrontCategoryTree $tree): JsonResponse
    {
        $out = [];
        $walk = function (array $nodes) use (&$walk, &$out) {
            foreach ($nodes as $n) {
                $out[] = ['url' => $n['url']];
                $walk($n['children']);
            }
        };
        $walk($tree->tree());

        return response()->json(['data' => $out])->header('Cache-Control', 'public, s-maxage=3600');
    }
}
