<?php

namespace App\Domain\Catalog\Models;

use App\Domain\Catalog\Enums\ContentSource;
use App\Domain\Catalog\Enums\ProductStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Product extends Model
{
    use HasFactory;

    protected $fillable = [
        'brand_id', 'category_id', 'title', 'slug', 'description', 'gtin', 'model_code',
        'attributes', 'images', 'status', 'seo_title', 'seo_description', 'content_source',
    ];

    protected $casts = [
        'attributes' => 'array',
        'images' => 'array',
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

    public function productImages(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderBy('position');
    }

    /** İşlenmiş ilk görsel (vitrin/admin küçük resim) */
    public function coverUrl(string $size = 'thumb'): ?string
    {
        $img = $this->relationLoaded('productImages')
            ? $this->productImages->firstWhere('status', ProductImage::DONE)
            : $this->productImages()->where('status', ProductImage::DONE)->first();

        return $img?->url($size);
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class);
    }

    /** /{kategori-slug}/{urun-slug}-p-{id} */
    public function urlPath(): string
    {
        return '/'.($this->category?->slug ?? 'urun')."/{$this->slug}-p-{$this->id}";
    }
}
