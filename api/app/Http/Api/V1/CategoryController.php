<?php

namespace App\Http\Api\V1;

use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Services\StorefrontCategoryTree;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

class CategoryController extends Controller
{
    public function index(StorefrontCategoryTree $tree): JsonResponse
    {
        return response()->json(['data' => $tree->tree()])->header('Cache-Control', 'public, s-maxage=60');
    }

    public function show(string $id): JsonResponse
    {
        $cat = ctype_digit($id) && strlen($id) < 10 ? Category::find((int) $id) : null;
        $lineage = $cat?->lineage();
        abort_if($cat === null || $lineage->contains(fn (Category $c) => ! $c->is_active), 404);

        return response()->json(['data' => [
            'id' => $cat->id,
            'name' => $cat->name,
            'slug' => $cat->slug,
            'url' => $cat->urlPath(),
            'breadcrumb' => $lineage->map(fn (Category $c) => ['name' => $c->name, 'url' => $c->urlPath()])->all(),
            'children' => $cat->children()->where('is_active', true)->orderBy('position')->orderBy('name')->get()
                ->map(fn (Category $c) => ['id' => $c->id, 'name' => $c->name, 'slug' => $c->slug, 'url' => $c->urlPath()])->all(),
        ]])->header('Cache-Control', 'public, s-maxage=60');
    }
}
