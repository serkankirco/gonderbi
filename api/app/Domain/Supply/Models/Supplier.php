<?php

namespace App\Domain\Supply\Models;

use App\Domain\Supply\Enums\OrderChannel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Supplier extends Model
{
    use HasFactory;

    protected $fillable = [
        'name', 'contact', 'order_channel', 'payment_term_days', 'sla_hours', 'min_stock_threshold', 'is_active', 'adopt_categories',
    ];

    protected $casts = [
        'contact' => 'array',
        'order_channel' => OrderChannel::class,
        'is_active' => 'boolean',
        'adopt_categories' => 'boolean',
    ];

    protected $attributes = ['contact' => '{}'];

    public function feeds(): HasMany
    {
        return $this->hasMany(SupplierFeed::class);
    }

    public function offers(): HasMany
    {
        return $this->hasMany(SupplierOffer::class);
    }

    public function categoryMaps(): HasMany
    {
        return $this->hasMany(CategoryMap::class);
    }

    public function attributeMaps(): HasMany
    {
        return $this->hasMany(AttributeMap::class);
    }
}
