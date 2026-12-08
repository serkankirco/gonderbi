<?php

namespace App\Console\Commands;

use App\Domain\Catalog\Images\ProductImageSync;
use App\Domain\Catalog\Jobs\DownloadProductImage;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductImage;
use Illuminate\Console\Command;

class SyncProductImagesCommand extends Command
{
    protected $signature = 'catalog:sync-images
        {--retry-failed : Hatalı görselleri yeniden kuyruğa at}
        {--status : Sadece durum özeti}';

    protected $description = 'Ürün görsellerini eşitler ve eksikleri indirme kuyruğuna atar (ilk kurulum / onarım).';

    public function handle(ProductImageSync $sync): int
    {
        if (! $this->option('status')) {
            $lastExisting = (int) ProductImage::max('id'); // bundan sonrakileri sync zaten kuyruğa atar
            $queued = 0;
            $bar = $this->output->createProgressBar(Product::count());
            Product::query()->select(['id', 'images'])->chunkById(500, function ($products) use ($sync, &$queued, $bar) {
                foreach ($products as $p) {
                    $queued += $sync->sync($p);
                    $bar->advance();
                }
            });
            $bar->finish();
            $this->newLine();

            // Eski satırlardan kuyruğu kaybolmuş olanlar (ör. redis temizlendi)
            $retry = ProductImage::where('id', '<=', $lastExisting)
                ->whereIn('status', $this->option('retry-failed') ? [ProductImage::PENDING, ProductImage::FAILED] : [ProductImage::PENDING]);
            $retry->clone()->update(['status' => ProductImage::PENDING, 'attempts' => 0]);
            $retry->clone()->select('id')->chunkById(1000, function ($rows) use (&$queued) {
                foreach ($rows as $r) {
                    DownloadProductImage::dispatch($r->id);
                    $queued++;
                }
            });

            $this->info("{$queued} indirme kuyruğa atıldı.");
        }

        $this->table(['Durum', 'Görsel'], ProductImage::query()
            ->selectRaw('status, count(*) as n')->groupBy('status')->get()
            ->map(fn ($r) => [$r->status, number_format($r->n, 0, ',', '.')]));

        return self::SUCCESS;
    }
}
