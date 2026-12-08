<?php

namespace App\Domain\Catalog\Jobs;

use App\Domain\Catalog\Images\ImageException;
use App\Domain\Catalog\Images\ImageFetcher;
use App\Domain\Catalog\Images\ImageProcessor;
use App\Domain\Catalog\Models\ProductImage;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/** Tek görsel: indir → checksum ile dedupe → WebP (ana + küçük) → disk/R2. */
class DownloadProductImage implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 50;

    /** @var list<int> */
    public array $backoff = [60, 600];

    public function __construct(public int $imageId)
    {
        $this->onConnection(config('images.queue_connection'))->onQueue(config('images.queue'));
    }

    public function handle(ImageFetcher $fetcher, ImageProcessor $processor): void
    {
        $image = ProductImage::find($this->imageId);
        if ($image === null || $image->status === ProductImage::DONE) {
            return; // ürün/görsel silinmiş ya da başka iş bitirmiş
        }

        $image->increment('attempts');

        try {
            $bytes = $fetcher->fetch($image->source_url);
            $checksum = hash('sha256', $bytes);
            $disk = Storage::disk(config('images.disk'));

            $known = ProductImage::where('checksum', $checksum)->where('status', ProductImage::DONE)->first();
            if ($known && $disk->exists(ProductImage::pathFor($checksum))) {
                $meta = ['width' => $known->width, 'height' => $known->height, 'bytes' => $known->bytes];
            } else {
                $out = $processor->process($bytes);
                foreach ($out['variants'] as $size => $webp) {
                    // İçerik adresli dosya (checksum) asla değişmez → CDN'de 1 yıl önbellek
                    $disk->put(ProductImage::pathFor($checksum, $size), $webp, [
                        'ContentType' => 'image/webp',
                        'CacheControl' => 'public, max-age=31536000, immutable',
                    ]);
                }
                $meta = ['width' => $out['width'], 'height' => $out['height'], 'bytes' => strlen($out['variants']['main'])];
            }

            $image->update($meta + [
                'status' => ProductImage::DONE,
                'checksum' => $checksum,
                'path' => ProductImage::pathFor($checksum),
                'error' => null,
            ]);
        } catch (ImageException $e) {
            $this->failWith($image, $e); // kalıcı: tekrar deneme
        } catch (Throwable $e) {
            if ($this->attempts() >= $this->tries) {
                $this->failWith($image, $e);

                return;
            }
            $image->update(['error' => Str::limit($e->getMessage(), 250)]);
            throw $e; // geçici (timeout, 5xx): kuyruk yeniden dener
        }
    }

    private function failWith(ProductImage $image, Throwable $e): void
    {
        $image->update(['status' => ProductImage::FAILED, 'error' => Str::limit($e->getMessage(), 250)]);
    }
}
