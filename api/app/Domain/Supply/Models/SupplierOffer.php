<?php

namespace App\Domain\Supply\Models;

use App\Domain\Catalog\Models\ProductVariant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupplierOffer extends Model
{
    use HasFactory;

    /** Bayat veri eşiği (CLAUDE.md §5.4) */
    public const STALE_AFTER_MINUTES = 120;

    protected $fillable = [
        'supplier_id', 'variant_id', 'category_map_id', 'supplier_sku', 'parent_sku', 'supplier_barcode', 'source_options', 'last_import_run_id', 'cost_price', 'currency', 'vat_rate',
        'stock', 'last_seen_at', 'is_active', 'review_reason',
    ];

    protected $casts = [
        'cost_price' => 'decimal:2',
        'vat_rate' => 'decimal:2',
        'stock' => 'integer',
        'last_seen_at' => 'datetime',
        'is_active' => 'boolean',
        'source_options' => 'array',
    ];

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id');
    }

    /**
     * Satılabilir: aktif, incelemede değil, taze, stok >= tedarikçi eşiği, tedarikçi aktif.
     */
    public function scopeSellable(Builder $q): Builder
    {
        return $q->where('supplier_offers.is_active', true)
            ->whereNull('supplier_offers.review_reason')
            ->where('supplier_offers.last_seen_at', '>=', now()->subMinutes(self::STALE_AFTER_MINUTES))
            ->whereHas('supplier', fn (Builder $s) => $s
                ->where('is_active', true)
                ->whereColumn('supplier_offers.stock', '>=', 'suppliers.min_stock_threshold'));
    }
}
