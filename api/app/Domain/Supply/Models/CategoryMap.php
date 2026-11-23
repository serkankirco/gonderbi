<?php

namespace App\Domain\Supply\Models;

use App\Domain\Catalog\Models\Category;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CategoryMap extends Model
{
    protected $fillable = ['supplier_id', 'source_path', 'category_id', 'confirmed_by', 'confirmed_at'];

    protected $casts = ['confirmed_at' => 'datetime'];

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }
}
