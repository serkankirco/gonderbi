<?php

namespace App\Domain\Catalog\Jobs;

use App\Domain\Catalog\Ai\ContentRewriter;
use App\Domain\Catalog\Models\Product;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Bir parti ürün için AI metin taslağı üretir → products.rewrite (rewrite_status = ready).
 * Ürünün yayındaki metnine dokunmaz; onay ContentRewriteService::apply ile.
 */
class RewriteProductContent implements ShouldQueue
{
    use Queueable;

    public const BATCH = 8;

    public int $timeout = 600;

    public int $tries = 1;

    /** @param  list<int>  $productIds */
    public function __construct(public array $productIds, public string $model)
    {
        $this->onConnection(config('import.queue_connection'))->onQueue(config('import.queue'));
    }

    public function handle(ContentRewriter $rewriter): void
    {
        $products = Product::with(['brand:id,name', 'category:id,name,path', 'variants:id,product_id,options'])
            ->whereIn('id', $this->productIds)->get();
        if ($products->isEmpty()) {
            return;
        }

        try {
            $results = $rewriter->rewrite($products->map(fn (Product $p) => self::input($p))->values()->all(), $this->model);
        } catch (Throwable $e) {
            Log::warning('content-rewrite: parti hatalı', ['ids' => $this->productIds, 'error' => $e->getMessage()]);
            Product::whereIn('id', $this->productIds)->update(['rewrite_status' => 'failed']);

            throw $e;
        }

        foreach ($products as $p) {
            $r = $results[$p->id] ?? null;
            $p->forceFill($r
                ? ['rewrite' => $r + ['model' => $this->model, 'generated_at' => now()->toIso8601String()], 'rewrite_status' => 'ready']
                : ['rewrite_status' => 'failed'])->saveQuietly(); // saveQuietly: taslak arama indexini tetiklemez
        }
    }

    /** Modele giden ürün verisi (kısa ve temiz) */
    public static function input(Product $p): array
    {
        $description = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(
            str_replace(['<br>', '<br/>', '<br />', '</p>', '</li>'], "\n", (string) $p->description),
        ))));

        return [
            'id' => $p->id,
            'title' => $p->title,
            'brand' => $p->brand?->name,
            'category' => $p->category?->breadcrumb(),
            'description' => mb_substr($description, 0, 3000) ?: null,
            'attributes' => is_array($p->attributes) ? array_slice($p->attributes, 0, 30, true) : [],
            'options' => self::options($p),
        ];
    }

    /** @return array<string,list<string>> ör. ['renk' => ['Siyah', 'Mavi']] */
    private static function options(Product $p): array
    {
        $out = [];
        foreach ($p->variants as $v) {
            foreach ((array) $v->options as $k => $val) {
                $out[$k][(string) $val] = true;
            }
        }

        return array_map('array_keys', $out);
    }
}
