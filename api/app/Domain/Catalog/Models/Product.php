<?php

namespace App\Domain\Catalog\Models;

use App\Domain\Catalog\Enums\ContentSource;
use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Supply\Models\SupplierOffer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Support\Str;
use Laravel\Scout\Searchable;

class Product extends Model
{
    use HasFactory, Searchable;

    protected $fillable = [
        'brand_id', 'category_id', 'title', 'slug', 'description', 'gtin', 'model_code',
        'attributes', 'images', 'status', 'seo_title', 'seo_description', 'content_source', 'rewrite', 'rewrite_status',
    ];

    protected $casts = [
        'attributes' => 'array',
        'images' => 'array',
        'rewrite' => 'array',
        'status' => ProductStatus::class,
        'content_source' => ContentSource::class,
    ];

    protected $attributes = [
        'attributes' => '{}',
        'images' => '[]',
        'status' => 'draft',
        'content_source' => 'supplier',
    ];

    protected static function booted(): void
    {
        static::saving(fn (Product $p) => $p->slug = $p->slug ?: Str::slug($p->title));
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function offers(): HasManyThrough
    {
        return $this->hasManyThrough(SupplierOffer::class, ProductVariant::class, 'product_id', 'variant_id');
    }

    public function productImages(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderBy('position');
    }

    /**
     * İşlenmiş ilk görsel (vitrin/admin küçük resim).
     * $fallback: henüz işlenmemişse tedarikçi URL'si (sadece admin önizleme; vitrin kullanmaz).
     */
    public function coverUrl(string $size = 'thumb', bool $fallback = false): ?string
    {
        $images = $this->relationLoaded('productImages') ? $this->productImages : $this->productImages()->get();
        $done = $images->firstWhere('status', ProductImage::DONE);

        return $done?->url($size) ?? ($fallback ? $images->first()?->source_url : null);
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class);
    }

    public function searchableAs(): string
    {
        return 'products';
    }

    /** Pasif ürün indexten düşer; taslaklar status filtresiyle vitrinden gizlenir. */
    public function shouldBeSearchable(): bool
    {
        return $this->status !== ProductStatus::Passive;
    }

    protected function makeAllSearchableUsing(Builder $query): Builder
    {
        return $query->with(['brand:id,name', 'category:id,name,slug,path', 'variants', 'productImages']);
    }

    /**
     * Vitrin fiyat/stok özeti (aktif varyantlardan). Para string decimal.
     *
     * @return array{price_min:?string,compare_at_price:?string,in_stock:bool,low_stock:bool,stock:int}
     */
    public function priceSummary(): array
    {
        $active = $this->variants->where('is_active', true);
        $cheapest = $active->filter(fn ($v) => $v->price !== null)->sortBy(fn ($v) => (float) $v->price)->first();
        $stock = (int) $active->sum('stock_cached');
        $compare = $cheapest?->compare_at_price !== null && (float) $cheapest->compare_at_price > (float) $cheapest->price
            ? (string) $cheapest->compare_at_price : null;

        return [
            'price_min' => $cheapest?->price !== null ? (string) $cheapest->price : null,
            'compare_at_price' => $compare,
            'in_stock' => $active->where('stock_cached', '>', 0)->isNotEmpty(),
            'low_stock' => $stock >= 1 && $stock <= 3,
            'stock' => $stock,
        ];
    }

    /** @return array<string,mixed> Meilisearch belgesi (facet: kategori ağacı, marka, fiyat, renk, beden) */
    public function toSearchableArray(): array
    {
        $this->loadMissing(['brand:id,name', 'category:id,name,slug,path', 'variants', 'productImages']);
        $active = $this->variants->where('is_active', true);
        $prices = $active->pluck('price')->filter()->map(fn ($p) => (float) $p);
        $options = fn (string $key) => $active->pluck("options.{$key}")->filter()->unique()->values()->all();

        return [
            'id' => $this->id,
            'title' => $this->title,
            'url' => $this->urlPath(),
            'brand' => $this->brand?->name,
            'brand_id' => $this->brand_id,
            'category' => $this->category?->breadcrumb(),
            'category_ids' => $this->category ? array_map('intval', explode('/', $this->category->path)) : [],
            'model_code' => $this->model_code,
            'gtin' => $this->gtin,
            'status' => $this->status?->value,
            'price_min' => $prices->min(),
            'price_max' => $prices->max(),
            'in_stock' => $active->where('stock_cached', '>', 0)->isNotEmpty(),
            'colors' => $options('renk'),
            'sizes' => $options('beden'),
            'image' => $this->coverUrl(),
            'compare_at_price' => ($s = $this->priceSummary())['compare_at_price'] !== null ? (float) $s['compare_at_price'] : null,
            'has_discount' => $s['compare_at_price'] !== null,
            'low_stock' => $s['low_stock'],
            'created_at' => $this->created_at?->getTimestamp(),
        ];
    }

    /** /{kategori-slug}/{urun-slug}-p-{id} */
    public function urlPath(): string
    {
        return '/'.($this->category?->slug ?? 'urun')."/{$this->slug}-p-{$this->id}";
    }
}
