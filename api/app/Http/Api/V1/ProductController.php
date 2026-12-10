<?php

namespace App\Http\Api\V1;

use App\Domain\Catalog\Search\ProductSearch;
use App\Domain\Catalog\Search\SearchQuery;
use App\Http\Api\V1\Resources\ProductCardResource;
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
}
