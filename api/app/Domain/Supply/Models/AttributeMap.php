<?php

namespace App\Domain\Supply\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttributeMap extends Model
{
    protected $fillable = ['supplier_id', 'source_key', 'source_value', 'target_key', 'target_value'];

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }
}
