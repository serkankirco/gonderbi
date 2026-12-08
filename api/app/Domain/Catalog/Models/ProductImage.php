<?php

namespace App\Domain\Catalog\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class ProductImage extends Model
{
    public const PENDING = 'pending';

    public const DONE = 'done';

    public const FAILED = 'failed';

    protected $fillable = [
        'product_id', 'source_url', 'source_hash', 'position', 'status', 'checksum', 'path',
        'width', 'height', 'bytes', 'attempts', 'error',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public static function pathFor(string $checksum, string $size = 'main'): string
    {
        $suffix = $size === 'main' ? '' : "_{$size}";

        return 'products/'.substr($checksum, 0, 2)."/{$checksum}{$suffix}.webp";
    }

    public function url(string $size = 'main'): ?string
    {
        return $this->checksum && $this->status === self::DONE
            ? Storage::disk(config('images.disk'))->url(self::pathFor($this->checksum, $size))
            : null;
    }
}
