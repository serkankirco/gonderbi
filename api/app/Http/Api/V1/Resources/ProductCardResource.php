<?php

namespace App\Http\Api\V1\Resources;

use App\Domain\Catalog\Models\Product;
use Brick\Math\BigDecimal;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Product */
class ProductCardResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $s = $this->priceSummary();
        $threshold = (string) config('pricing.free_shipping_threshold');

        return [
            'id' => $this->id,
            'title' => $this->title,
            'brand' => $this->brand?->name,
            'url' => $this->urlPath(),
            'image' => $this->coverUrl(),
            'price_min' => $s['price_min'],
            'compare_at_price' => $s['compare_at_price'],
            'in_stock' => $s['in_stock'],
            'low_stock' => $s['low_stock'],
            'free_shipping' => $s['price_min'] !== null && BigDecimal::of($s['price_min'])->isGreaterThanOrEqualTo($threshold),
            'colors_count' => $this->variants->where('is_active', true)->pluck('options.renk')->filter()->unique()->count(),
        ];
    }
}
