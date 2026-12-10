<?php

namespace App\Domain\Import\Services;

use App\Domain\Catalog\Enums\ContentSource;
use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Images\ProductImageSync;
use App\Domain\Catalog\Models\Brand;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Import\Data\NormalizedOfferData;
use App\Domain\Import\Data\NormalizedVariantData;
use App\Domain\Import\Enums\ImportType;
use App\Domain\Import\Models\ImportRun;
use App\Domain\Supply\Models\AttributeMap;
use App\Domain\Supply\Models\CategoryMap;
use App\Domain\Supply\Models\Supplier;
use App\Domain\Supply\Models\SupplierOffer;
use App\Domain\Supply\Services\CategoryMapService;
use App\Domain\Supply\Services\OptionNormalizer;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Normalize edilmiş ürünü kataloğa işler (CLAUDE.md §5.1 adım 5-6).
 *
 * Ürün bulma sırası:
 *   1. Bu tedarikçinin bu SKU'lu teklifi zaten varsa → onun varyantı/ürünü
 *   2. Aynı ana SKU'lu (parent_sku) başka teklif varsa → onun ürünü (yeni varyant eklendi)
 *   3. Geçerli GTIN başka bir varyantta varsa → o varyant (çok tedarikçili eşleşme)
 *   4. Yoksa yeni ürün (draft)
 *
 * Stok senkronunda yeni ürün açılmaz; sadece mevcut teklifin stok/fiyatı güncellenir.
 */
class OfferUpserter
{
    /** @var array<string,array{map:int,category:int|null}> */
    private array $categoryCache = [];

    /** @var array<string,int> */
    private array $brandCache = [];

    private ?OptionNormalizer $optionNormalizer = null;

    /** @var array<string,array<string,true>> */
    private array $seenOptions = [];

    public function __construct(
        private readonly Supplier $supplier,
        private readonly ImportRun $run,
        private readonly ImportStats $stats,
    ) {}

    /** @return list<int> etkilenen varyant id'leri (fiyat yeniden hesaplanacak) */
    public function upsert(NormalizedOfferData $item): array
    {
        return $this->run->type === ImportType::Stock
            ? $this->stockOnly($item)
            : DB::transaction(fn () => $this->full($item));
    }

    /** @return list<int> */
    private function full(NormalizedOfferData $item): array
    {
        $skus = array_map(fn ($v) => $v->supplierSku, $item->variants);
        $existing = SupplierOffer::with('variant')
            ->where('supplier_id', $this->supplier->id)
            ->whereIn('supplier_sku', $skus)
            ->lockForUpdate()
            ->get()->keyBy('supplier_sku');

        $product = $this->findProduct($item, $existing);
        $categoryMap = $this->categoryMap($item->categoryPath);
        $categoryId = $categoryMap['category'] ?? null;

        if (! $product) {
            $product = $this->createProduct($item, $categoryId);
        } else {
            $this->refreshProduct($product, $item, $categoryId);
        }
        if (($product->wasRecentlyCreated || $product->wasChanged('images'))
            && ($queued = app(ProductImageSync::class)->sync($product)) > 0) {
            $this->stats->add('images_queued', $queued);
        }

        $touched = [];
        foreach ($item->variants as $v) {
            $offer = $existing->get($v->supplierSku) ?? new SupplierOffer([
                'supplier_id' => $this->supplier->id,
                'supplier_sku' => $v->supplierSku,
            ]);

            $options = $this->options()->normalize($v->options);
            $this->recordOptions($v->options);

            $variant = $offer->variant ?? $this->findOrCreateVariant($product, $v, $options);
            if ($options !== [] && ! self::sameOptions($variant->options ?? [], $options)) {
                $variant->update(['options' => (object) $options]); // eşleme/temizlik sonrası yazım değişti
            }

            $this->fillOffer($offer, $v, $item);
            $offer->variant_id = $variant->id;
            $offer->category_map_id = $categoryMap['map'] ?? null;
            $offer->parent_sku = $item->parentSku;
            $offer->supplier_barcode = $v->supplierBarcode;
            $offer->source_options = $v->options ?: null;
            $offer->last_import_run_id = $this->run->id;

            $this->stats->add($offer->exists ? 'updated' : 'created');
            $offer->save();

            $touched[] = $variant->id;
        }

        return $touched;
    }

    /** @return list<int> */
    private function stockOnly(NormalizedOfferData $item): array
    {
        $skus = array_map(fn ($v) => $v->supplierSku, $item->variants);
        $existing = SupplierOffer::where('supplier_id', $this->supplier->id)
            ->whereIn('supplier_sku', $skus)->get()->keyBy('supplier_sku');

        $touched = [];
        foreach ($item->variants as $v) {
            $offer = $existing->get($v->supplierSku);
            if (! $offer) {
                $this->stats->add('skipped'); // yeni ürün: gece full sync'te açılır

                continue;
            }
            $this->fillOffer($offer, $v, $item);
            // last_import_run_id dokunulmaz: deaktivasyon yalnız full run'ın işi
            $offer->save();
            $this->stats->add('updated');
            if ($offer->variant_id) {
                $touched[] = $offer->variant_id;
            }
        }

        return $touched;
    }

    private function fillOffer(SupplierOffer $offer, NormalizedVariantData $v, NormalizedOfferData $item): void
    {
        // Fiyat sıçraması (§5.4): %50'den fazla değişim → yayından al, incele
        if ($offer->exists && $offer->cost_price !== null && $offer->review_reason === null) {
            $old = BigDecimal::of((string) $offer->cost_price);
            if ($old->isGreaterThan(0)) {
                $ratio = BigDecimal::of($v->costPrice)->minus($old)->abs()->dividedBy($old, 4, RoundingMode::HalfUp);
                if ($ratio->isGreaterThan((string) config('import.price_jump_ratio'))) {
                    $offer->review_reason = 'price_jump';
                    $this->stats->add('price_jumps');
                }
            }
        }

        $offer->cost_price = $v->costPrice;
        $offer->currency = $item->currency;
        $offer->vat_rate = $item->vatRate;
        $offer->stock = $v->stock;
        $offer->last_seen_at = now();
        $offer->is_active = true;
    }

    private function findProduct(NormalizedOfferData $item, $existing): ?Product
    {
        foreach ($existing as $offer) {
            if ($offer->variant) {
                return $offer->variant->product;
            }
        }

        $sibling = SupplierOffer::with('variant.product')
            ->where('supplier_id', $this->supplier->id)
            ->where('parent_sku', $item->parentSku)
            ->whereNotNull('variant_id')
            ->first();
        if ($sibling?->variant) {
            return $sibling->variant->product;
        }

        foreach ($item->variants as $v) {
            if ($v->gtin && $match = ProductVariant::where('gtin', $v->gtin)->first()) {
                return $match->product;
            }
        }
        if ($item->gtin && $match = Product::where('gtin', $item->gtin)->first()) {
            return $match;
        }

        return null;
    }

    private function options(): OptionNormalizer
    {
        return $this->optionNormalizer ??= OptionNormalizer::forSupplier($this->supplier->id);
    }

    /** Görülen (anahtar, ham değer) çiftleri özellik eşleştirme ekranına düşer. */
    private function recordOptions(array $options): void
    {
        $new = [];
        foreach ($options as $key => $value) {
            $value = trim((string) $value);
            if ($value === '' || isset($this->seenOptions[$key][$value])) {
                continue;
            }
            $this->seenOptions[$key][$value] = true;
            $new[] = [
                'supplier_id' => $this->supplier->id, 'source_key' => $key, 'source_value' => mb_substr($value, 0, 255),
                'target_key' => $key, 'created_at' => now(), 'updated_at' => now(),
            ];
        }
        if ($new !== []) {
            AttributeMap::insertOrIgnore($new);
        }
    }

    public static function sameOptions(array $a, array $b): bool
    {
        ksort($a);
        ksort($b);

        return $a == $b;
    }

    private function findOrCreateVariant(Product $product, NormalizedVariantData $v, array $options): ProductVariant
    {
        if ($v->gtin && $match = ProductVariant::where('gtin', $v->gtin)->first()) {
            return $match;
        }

        // Aynı ürün altında aynı seçenekli varyant (ör. ikinci tedarikçi, GTIN'siz)
        $match = $product->variants()
            ->whereRaw('options = ?::jsonb', [json_encode((object) $options)])
            ->first();
        if ($match) {
            return $match;
        }

        $variant = $product->variants()->create([
            'sku' => 'TMP-'.Str::uuid(),
            'gtin' => $v->gtin,
            'options' => (object) $options,
            'is_active' => false,
        ]);
        $variant->update(['sku' => sprintf('GB%07d', $variant->id)]);
        $this->stats->add('variants_created');

        return $variant;
    }

    private function createProduct(NormalizedOfferData $item, ?int $categoryId): Product
    {
        $this->stats->add('products_created');
        if ($categoryId === null) {
            $this->stats->add('pending_category');
        }

        // Tedarikçi metni olduğu gibi yayınlanmaz (§10): her yeni ürün taslak başlar
        return Product::create([
            'title' => Str::limit($item->title, 250, ''),
            'description' => $item->description,
            'brand_id' => $this->brandId($item->brand),
            'category_id' => $categoryId,
            'gtin' => $item->gtin,
            'model_code' => $item->modelCode,
            'attributes' => $item->attributes,
            'images' => $item->images,
            'status' => ProductStatus::Draft,
            'content_source' => ContentSource::Supplier,
        ]);
    }

    private function refreshProduct(Product $product, NormalizedOfferData $item, ?int $categoryId): void
    {
        // AI/manuel düzenlenmiş içerik ezilmez
        if ($product->content_source === ContentSource::Supplier) {
            $product->fill([
                'title' => Str::limit($item->title, 250, ''),
                'description' => $item->description,
                'images' => $item->images ?: $product->images,
                'attributes' => array_merge($product->attributes ?? [], $item->attributes),
            ]);
        }
        $product->brand_id ??= $this->brandId($item->brand);
        $product->category_id ??= $categoryId;
        $product->model_code ??= $item->modelCode;

        if ($product->isDirty()) {
            $product->save();
        }
    }

    /** @return array{map:int,category:int|null}|null */
    private function categoryMap(?string $path): ?array
    {
        if ($path === null) {
            return null;
        }

        return $this->categoryCache[$path] ??= (function () use ($path) {
            $map = CategoryMap::firstOrCreate(['supplier_id' => $this->supplier->id, 'source_path' => $path]);

            if ($map->category_id === null && $this->supplier->adopt_categories) {
                app(CategoryMapService::class)->adopt($map, null);
            }

            return ['map' => $map->id, 'category' => $map->category_id];
        })();
    }

    private function brandId(?string $name): ?int
    {
        if ($name === null || ($slug = Str::slug($name)) === '') {
            return null;
        }

        return $this->brandCache[$slug] ??= Brand::firstOrCreate(['slug' => $slug], ['name' => $name])->id;
    }
}
