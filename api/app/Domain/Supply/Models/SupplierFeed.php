<?php

namespace App\Domain\Supply\Models;

use App\Domain\Import\Models\ImportRun;
use App\Domain\Supply\Enums\FeedFormat;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SupplierFeed extends Model
{
    use HasFactory;

    protected $fillable = [
        'supplier_id', 'url', 'format', 'encoding', 'mapping', 'full_sync_cron', 'stock_sync_cron',
        'etag', 'last_modified', 'last_run_at', 'last_success_at', 'is_active',
    ];

    protected $casts = [
        'format' => FeedFormat::class,
        'mapping' => 'array',
        'last_run_at' => 'datetime',
        'last_success_at' => 'datetime',
        'is_active' => 'boolean',
    ];

    protected $attributes = ['mapping' => '{}'];

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function runs(): HasMany
    {
        return $this->hasMany(ImportRun::class);
    }
}
