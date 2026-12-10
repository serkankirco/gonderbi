<?php

namespace App\Http\Api\V1;

use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Search\ProductSearch;
use App\Domain\Catalog\Search\SearchQuery;
use App\Http\Api\V1\Resources\ProductCardResource;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SuggestController extends Controller
{
    public function __invoke(Request $request, ProductSearch $search): JsonResponse
    {
        $q = is_string($request->query('q')) ? trim($request->query('q')) : '';
        if (mb_strlen($q) < 2) {
            return response()->json(['products' => [], 'categories' => []]);
        }
        $q = mb_substr($q, 0, 100);

        $products = $search->search(new SearchQuery(q: $q, perPage: 5))->products;
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q).'%';
        $categories = Category::where('is_active', true)->where('name', 'ilike', $like)
            ->whereHas('products', fn ($p) => $p->where('status', 'active'))
            ->orderByRaw('length(name)')->limit(3)->get()
            ->map(fn (Category $c) => ['name' => $c->name, 'url' => $c->urlPath()]);

        return response()->json([
            'products' => ProductCardResource::collection($products)->resolve($request),
            'categories' => $categories,
        ])->header('Cache-Control', 'public, s-maxage=30');
    }
}
