<?php

namespace App\Domain\Import\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ImportError extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['import_run_id', 'supplier_sku', 'code', 'message', 'payload'];

    protected $casts = ['payload' => 'array'];

    public function run(): BelongsTo
    {
        return $this->belongsTo(ImportRun::class, 'import_run_id');
    }
}
