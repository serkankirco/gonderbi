<?php

namespace App\Domain\Catalog\Models;

use App\Domain\Supply\Models\SupplierOffer;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * price / stock_cached: vitrin cache'i. Kaynak her zaman supplier_offers.
 */
class ProductVariant extends Model
{
    use HasFactory;

    protected $fillable = [
        'product_id', 'sku', 'gtin', 'options', 'price', 'compare_at_price', 'stock_cached', 'is_active',
    ];

    protected $casts = [
        'options' => 'array',
        'price' => 'decimal:2',
        'compare_at_price' => 'decimal:2',
        'stock_cached' => 'integer',
        'is_active' => 'boolean',
    ];

    protected $attributes = ['options' => '{}'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function offers(): HasMany
    {
        return $this->hasMany(SupplierOffer::class, 'variant_id');
    }
}
