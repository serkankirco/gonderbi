<?php

namespace App\Http\Api\V1;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Search\ProductSearch;
use App\Domain\Catalog\Search\SearchQuery;
use App\Http\Api\V1\Resources\ProductCardResource;
use App\Http\Api\V1\Resources\ProductDetailResource;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    public function index(Request $request, ProductSearch $search): JsonResponse
    {
        $result = $search->search(SearchQuery::fromRequest($request));

        return response()->json([
            'data' => ProductCardResource::collection($result->products)->resolve($request),
            'facets' => $result->facets,
            'meta' => [
                'total' => $result->total,
                'page' => $result->page,
                'per_page' => $result->perPage,
                'last_page' => $result->lastPage(),
            ],
        ])->header('Cache-Control', 'public, s-maxage=30');
    }

    public function show(string $id): JsonResponse
    {
        $product = ctype_digit($id) && strlen($id) < 10
            ? Product::where('status', ProductStatus::Active)
                ->with(['brand:id,name', 'category:id,name,slug,path', 'variants', 'productImages'])
                ->find((int) $id)
            : null;
        abort_if($product === null, 404);

        $related = $product->category_id === null ? collect() : Product::query()
            ->where('status', ProductStatus::Active)
            ->where('category_id', $product->category_id)
            ->whereKeyNot($product->id)
            ->whereHas('variants', fn ($v) => $v->where('is_active', true)->where('stock_cached', '>', 0))
            ->with(['brand:id,name', 'category:id,name,slug,path', 'variants', 'productImages'])
            ->latest('id')->limit(8)->get();

        return (new ProductDetailResource($product, $related))->response()
            ->header('Cache-Control', 'public, s-maxage=60');
    }
}
