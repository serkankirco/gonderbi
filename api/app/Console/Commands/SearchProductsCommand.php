<?php

namespace App\Console\Commands;

use App\Domain\Catalog\Models\Product;
use Illuminate\Console\Command;

/** Arama indexini terminalden denemek için (vitrin API'si Sprint 4'te). */
class SearchProductsCommand extends Command
{
    protected $signature = 'catalog:search {q? : Aranacak metin} {--stock : Sadece stokta olanlar}';

    protected $description = 'Ürün arama indexinde arama yapar ve ilk sonuçları gösterir.';

    public function handle(): int
    {
        $search = Product::search((string) $this->argument('q'));
        if ($this->option('stock')) {
            $search->where('in_stock', true);
        }

        $results = $search->take(10)->get();
        $this->info("Toplam (ilk sayfa): {$results->count()}");
        $this->table(['ID', 'Başlık', 'Durum'], $results->map(fn (Product $p) => [
            $p->id, mb_strimwidth($p->title, 0, 70, '…'), $p->status->value,
        ]));

        return self::SUCCESS;
    }
}
