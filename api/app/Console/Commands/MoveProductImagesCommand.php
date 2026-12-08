<?php

namespace App\Console\Commands;

use App\Domain\Catalog\Models\ProductImage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * İşlenmiş görselleri bir diskten diğerine kopyalar (ör. public → r2).
 * Kaynak silinmez; IMAGE_DISK değiştirildikten ve kontrol edildikten sonra elle temizlenir.
 */
class MoveProductImagesCommand extends Command
{
    protected $signature = 'catalog:move-images {to : Hedef disk (ör. r2)} {--from=public : Kaynak disk} {--check : Sadece bağlantı testi}';

    protected $description = 'Ürün görsellerini başka diske kopyalar (R2 geçişi).';

    public function handle(): int
    {
        $from = Storage::disk($this->option('from'));
        $to = Storage::disk($this->argument('to'));

        try {
            $probe = 'products/.probe-'.bin2hex(random_bytes(4));
            $to->put($probe, 'ok');
            $ok = $to->get($probe) === 'ok';
            $to->delete($probe);
            if (! $ok) {
                throw new \RuntimeException('Yazılan okunamadı');
            }
        } catch (Throwable $e) {
            $this->error("Hedef diske erişilemedi: {$e->getMessage()}");

            return self::FAILURE;
        }
        $this->info("Bağlantı tamam. Örnek adres: {$to->url('products/ab/ornek.webp')}");

        if ($this->option('check')) {
            return self::SUCCESS;
        }

        $checksums = ProductImage::where('status', ProductImage::DONE)->whereNotNull('checksum')->distinct()->pluck('checksum');
        $bar = $this->output->createProgressBar($checksums->count());
        $copied = $missing = 0;

        foreach ($checksums as $checksum) {
            foreach (array_keys(config('images.sizes')) as $size) {
                $path = ProductImage::pathFor($checksum, $size);
                if ($to->exists($path)) {
                    continue;
                }
                if (! $from->exists($path)) {
                    // Kaynakta yok: yeniden indirilsin (IMAGE_DISK değişince catalog:sync-images kuyruğa atar)
                    ProductImage::where('checksum', $checksum)->update(['status' => ProductImage::PENDING, 'attempts' => 0]);
                    $missing++;

                    continue 2;
                }
                $to->put($path, $from->get($path), [
                    'ContentType' => 'image/webp',
                    'CacheControl' => 'public, max-age=31536000, immutable',
                ]);
                $copied++;
            }
            $bar->advance();
        }
        $bar->finish();
        $this->newLine();
        $this->info("{$copied} dosya kopyalandı.");
        if ($missing > 0) {
            $this->warn("{$missing} görsel kaynakta yoktu, yeniden indirilecek olarak işaretlendi. IMAGE_DISK değiştikten sonra: php artisan catalog:sync-images");
        }

        return self::SUCCESS;
    }
}
