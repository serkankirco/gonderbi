<?php

namespace App\Domain\Supply\Models;

use App\Domain\Catalog\Models\Category;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CategoryMap extends Model
{
    protected $fillable = [
        'supplier_id', 'source_path', 'category_id', 'confirmed_by', 'confirmed_at',
        'suggested_category_id', 'suggested_path', 'suggestion_confidence', 'suggestion_reason', 'suggested_at',
    ];

    protected $casts = [
        'confirmed_at' => 'datetime',
        'suggested_at' => 'datetime',
        'suggestion_confidence' => 'float',
    ];

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function suggestedCategory(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'suggested_category_id');
    }

    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    public function offers(): HasMany
    {
        return $this->hasMany(SupplierOffer::class);
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->whereNull('category_id');
    }

    public function hasSuggestion(): bool
    {
        return $this->suggested_category_id !== null || filled($this->suggested_path);
    }
}
