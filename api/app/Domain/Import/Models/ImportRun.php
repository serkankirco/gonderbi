<?php

namespace App\Domain\Import\Models;

use App\Domain\Import\Enums\ImportStatus;
use App\Domain\Import\Enums\ImportType;
use App\Domain\Supply\Models\SupplierFeed;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ImportRun extends Model
{
    protected $fillable = [
        'supplier_feed_id', 'type', 'status', 'started_at', 'finished_at', 'stats', 'error_message', 'archive_path',
    ];

    protected $casts = [
        'type' => ImportType::class,
        'status' => ImportStatus::class,
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
        'stats' => 'array',
    ];

    protected $attributes = ['stats' => '{}', 'status' => 'pending'];

    public function feed(): BelongsTo
    {
        return $this->belongsTo(SupplierFeed::class, 'supplier_feed_id');
    }

    public function errors(): HasMany
    {
        return $this->hasMany(ImportError::class);
    }
}
