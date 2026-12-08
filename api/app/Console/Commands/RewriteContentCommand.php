<?php

namespace App\Console\Commands;

use App\Domain\Catalog\Enums\ContentSource;
use App\Domain\Catalog\Jobs\RewriteProductContent;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

class RewriteContentCommand extends Command
{
    protected $signature = 'catalog:rewrite-content
        {--limit=50 : Kaç ürün}
        {--model= : Model (varsayılan ANTHROPIC_CONTENT_MODEL)}
        {--category= : Sadece bu kategori ve altı (id)}
        {--ids= : Virgülle ürün id listesi}
        {--redo : Taslağı olanları da yeniden yaz}
        {--queue : Kuyruğa at (varsayılan: hemen çalıştır, ilerlemeyi göster)}';

    protected $description = 'Ürün başlık/açıklamalarını AI ile yeniden yazar; sonuç panelde onaya düşer.';

    public function handle(): int
    {
        if (blank(config('services.anthropic.key'))) {
            $this->error('ANTHROPIC_API_KEY tanımlı değil (api/.env).');

            return self::FAILURE;
        }

        $model = $this->option('model') ?: config('services.anthropic.content_model');
        $ids = $this->query()->limit((int) $this->option('limit'))->pluck('id');
        if ($ids->isEmpty()) {
            $this->info('Yazılacak ürün yok.');

            return self::SUCCESS;
        }
        $this->info("{$ids->count()} ürün, model: {$model}");

        $batches = $ids->chunk(RewriteProductContent::BATCH);
        if ($this->option('queue')) {
            $batches->each(fn ($c) => RewriteProductContent::dispatch($c->values()->all(), $model));
            $this->info("{$batches->count()} parti kuyruğa atıldı.");

            return self::SUCCESS;
        }

        $bar = $this->output->createProgressBar($ids->count());
        foreach ($batches as $chunk) {
            try {
                app()->call([new RewriteProductContent($chunk->values()->all(), $model), 'handle']);
            } catch (\Throwable $e) {
                $this->newLine();
                $this->warn('Parti atlandı: '.$e->getMessage());
            }
            $bar->advance($chunk->count());
        }
        $bar->finish();
        $this->newLine();

        $ready = Product::whereIn('id', $ids)->where('rewrite_status', 'ready')->count();
        $this->info("{$ready} taslak hazır → panel: Katalog → İçerik onayı");

        return self::SUCCESS;
    }

    private function query(): Builder
    {
        if ($list = $this->option('ids')) {
            return Product::whereIn('id', array_map('intval', explode(',', $list)));
        }

        return Product::query()
            ->where('content_source', ContentSource::Supplier)
            ->when(! $this->option('redo'), fn ($q) => $q->whereNull('rewrite_status'))
            ->when($this->option('category'), function ($q, $id) {
                $cat = Category::findOrFail($id);
                $q->whereIn('category_id', Category::where('id', $cat->id)->orWhere('path', 'like', "{$cat->path}/%")->select('id'));
            })
            // Önce satılabilir ürünler: deneme vitrine çıkacaklarla başlasın
            ->whereHas('variants', fn ($q) => $q->where('is_active', true)->where('stock_cached', '>', 0))
            ->orderBy('id');
    }
}
