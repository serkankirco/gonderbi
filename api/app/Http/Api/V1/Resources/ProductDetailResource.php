<?php

namespace App\Http\Api\V1\Resources;

use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductImage;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Supply\Models\SupplierOffer;
use Brick\Math\BigDecimal;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** @mixin Product */
class ProductDetailResource extends JsonResource
{
    private const DEFAULT_DISPATCH_DAYS = 2;

    /** @param Collection<int,Product> $related */
    public function __construct(Product $resource, private readonly Collection $related)
    {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        $s = $this->priceSummary();
        $active = $this->variants->where('is_active', true)->sortBy('id')->values();
        $threshold = (string) config('pricing.free_shipping_threshold');
        $optionValues = fn (string $key) => $active->pluck("options.{$key}")->filter()->unique()->values()->all();

        return [
            'id' => $this->id,
            'title' => $this->title,
            'slug' => $this->slug,
            'url' => $this->urlPath(),
            'brand' => $this->brand ? ['id' => $this->brand->id, 'name' => $this->brand->name] : null,
            'breadcrumb' => $this->category
                ? $this->category->lineage()->map(fn (Category $c) => ['name' => $c->name, 'url' => $c->urlPath()])->all()
                : [],
            'description' => $this->description,
            'images' => $this->productImages->where('status', ProductImage::DONE)->values()
                ->map(fn (ProductImage $i) => ['main' => $i->url('main'), 'thumb' => $i->url('thumb')])->all(),
            'attributes' => (object) ($this->getAttribute('attributes') ?? []),
            'options' => array_filter(['renk' => $optionValues('renk'), 'beden' => $optionValues('beden')]),
            'variants' => $active->map(fn (ProductVariant $v) => [
                'id' => $v->id,
                'sku' => $v->sku,
                'options' => (object) ($v->options ?? []),
                'price' => $v->price !== null ? (string) $v->price : null,
                'compare_at_price' => $v->compare_at_price !== null && $v->price !== null && (float) $v->compare_at_price > (float) $v->price
                    ? (string) $v->compare_at_price : null,
                'in_stock' => $v->stock_cached > 0,
                'low_stock' => $v->stock_cached >= 1 && $v->stock_cached <= 3,
            ])->all(),
            'price_min' => $s['price_min'],
            'compare_at_price' => $s['compare_at_price'],
            'in_stock' => $s['in_stock'],
            'shipping' => [
                'free' => $s['price_min'] !== null && BigDecimal::of($s['price_min'])->isGreaterThanOrEqualTo($threshold),
                'threshold' => number_format((float) $threshold, 2, '.', ''),
            ],
            'dispatch_days' => $this->dispatchDays($active),
            'seo' => [
                'title' => $this->seo_title ?: $this->title,
                'description' => $this->seo_description
                    ?: Str::limit(trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $this->description)))), 160, '…'),
            ],
            'related' => ProductCardResource::collection($this->related)->resolve($request),
        ];
    }

    /** En hızlı aktif teklifin tedarikçi SLA'sı → iş günü (yukarı yuvarlanır). */
    private function dispatchDays(Collection $active): int
    {
        $hours = SupplierOffer::query()
            ->join('suppliers', 'suppliers.id', '=', 'supplier_offers.supplier_id')
            ->whereIn('supplier_offers.variant_id', $active->pluck('id'))
            ->where('supplier_offers.is_active', true)
            ->whereNotNull('suppliers.sla_hours')
            ->min('suppliers.sla_hours');

        return $hours ? max(1, (int) ceil($hours / 24)) : self::DEFAULT_DISPATCH_DAYS;
    }
}
