<?php

namespace App\Domain\Catalog\Services;

use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Pricing\Services\PriceCalculator;
use App\Domain\Supply\Models\SupplierOffer;
use Brick\Math\BigDecimal;

/**
 * Varyantın vitrin fiyatı/stoğu (cache) = satılabilir teklifler arasında satış fiyatı en düşük olan.
 * Eşitlikte SLA'sı kısa tedarikçi (CLAUDE.md §6). Satılabilir teklif yoksa varyant kapanır.
 */
class VariantRecalculator
{
    /** @var array<int, list<int>> */
    private array $ancestry = [];

    public function __construct(private readonly PriceCalculator $prices) {}

    /**
     * @param  iterable<int>  $variantIds
     * @return int güncellenen varyant sayısı
     */
    public function recalculate(iterable $variantIds): int
    {
        $ids = collect($variantIds)->filter()->unique()->values();
        $changed = 0;
        $products = [];

        foreach ($ids->chunk(500) as $chunk) {
            $variants = ProductVariant::with('product:id,brand_id,category_id')
                ->whereIn('id', $chunk)->get();

            $offers = SupplierOffer::sellable()->with('supplier:id,sla_hours')
                ->whereIn('variant_id', $chunk)->get()->groupBy('variant_id');

            foreach ($variants as $variant) {
                $best = null;
                foreach ($offers->get($variant->id, []) as $offer) {
                    $price = $this->prices->salePrice(
                        (string) $offer->cost_price,
                        $offer->supplier_id,
                        $variant->product?->brand_id,
                        $this->ancestry($variant->product?->category_id),
                    );
                    $candidate = [$price, $offer->supplier->sla_hours, $offer];
                    if ($best === null || $this->better($candidate, $best)) {
                        $best = $candidate;
                    }
                }

                if ($best) {
                    $variant->price = $best[0];
                    $variant->stock_cached = $best[2]->stock;
                    $variant->is_active = true;
                } else {
                    $variant->stock_cached = 0;
                    $variant->is_active = false; // fiyat korunur: "tükendi" sayfası için
                }

                if ($variant->isDirty()) {
                    $variant->save();
                    $changed++;
                    $products[$variant->product_id] = true;
                }
            }
        }

        // Fiyat/stok değişen ürünler arama indexinde güncellenir (SCOUT_QUEUE ile kuyrukta)
        if ($products !== []) {
            Product::whereIn('id', array_keys($products))->searchable();
        }

        return $changed;
    }

    private function better(array $a, array $b): bool
    {
        $cmp = BigDecimal::of($a[0])->compareTo($b[0]);

        return $cmp < 0 || ($cmp === 0 && $a[1] < $b[1]);
    }

    /** @return list<int> */
    private function ancestry(?int $categoryId): array
    {
        if (! $categoryId) {
            return [];
        }

        return $this->ancestry[$categoryId] ??= array_map('intval', explode('/',
            (string) Category::whereKey($categoryId)->value('path')));
    }
}
