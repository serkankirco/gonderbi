<?php

namespace App\Domain\Pricing\Models;

use App\Domain\Catalog\Models\Brand;
use App\Domain\Catalog\Models\Category;
use App\Domain\Pricing\Jobs\RecalculatePrices;
use App\Domain\Supply\Models\Supplier;
use Illuminate\Database\Eloquent\Model;

class PriceRule extends Model
{
    public const SCOPES = [
        'supplier' => 'Tedarikçi',
        'brand' => 'Marka',
        'category' => 'Kategori',
        'global' => 'Genel',
    ];

    public const ROUNDINGS = [
        'x.90' => 'x,90 (ör. 1.249,90)',
        'x.99' => 'x,99 (ör. 1.249,99)',
        'none' => 'Yuvarlama yok',
    ];

    protected $fillable = [
        'scope', 'scope_id', 'margin_percent', 'min_margin_amount', 'rounding', 'priority', 'is_active',
    ];

    protected $casts = [
        'margin_percent' => 'decimal:2',
        'min_margin_amount' => 'decimal:2',
        'is_active' => 'boolean',
        'scope_id' => 'integer',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $rule) {
            if ($rule->scope === 'global') {
                $rule->scope_id = null;
            }
        });

        // Kural değişince vitrin fiyatları yeniden hesaplanır (kuyrukta, commit sonrası)
        $recalc = fn () => RecalculatePrices::dispatch()->afterCommit();
        static::saved(fn (self $rule) => $rule->wasChanged(['scope', 'scope_id', 'margin_percent', 'min_margin_amount', 'rounding', 'priority', 'is_active']) || $rule->wasRecentlyCreated ? $recalc() : null);
        static::deleted($recalc);
    }

    /** Kuralın hedefi: "Kategori: Elektronik > Kılıf" */
    public function targetLabel(): string
    {
        $name = match ($this->scope) {
            'category' => Category::find($this->scope_id)?->breadcrumb(),
            'brand' => Brand::whereKey($this->scope_id)->value('name'),
            'supplier' => Supplier::whereKey($this->scope_id)->value('name'),
            default => null,
        };

        return $this->scope === 'global' ? 'Tüm ürünler' : ($name ?? 'Silinmiş kayıt');
    }
}
