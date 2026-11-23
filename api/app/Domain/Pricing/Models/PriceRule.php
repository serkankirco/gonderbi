<?php

namespace App\Domain\Pricing\Models;

use Illuminate\Database\Eloquent\Model;

class PriceRule extends Model
{
    protected $fillable = [
        'scope', 'scope_id', 'margin_percent', 'min_margin_amount', 'rounding', 'priority', 'is_active',
    ];

    protected $casts = [
        'margin_percent' => 'decimal:2',
        'min_margin_amount' => 'decimal:2',
        'is_active' => 'boolean',
    ];
}
