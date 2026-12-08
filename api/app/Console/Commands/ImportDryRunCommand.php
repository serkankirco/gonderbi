<?php

namespace App\Console\Commands;

use App\Domain\Import\Download\FeedDownloader;
use App\Domain\Import\Enums\ImportType;
use App\Domain\Import\Exceptions\InvalidFeedItem;
use App\Domain\Import\Mapping\MappingAdapter;
use App\Domain\Import\Parsing\StreamingXmlParser;
use App\Domain\Supply\Models\CategoryMap;
use App\Domain\Supply\Models\SupplierFeed;
use App\Domain\Supply\Models\SupplierOffer;
use Illuminate\Console\Command;

/**
 * Veritabanına yazmadan feed raporu: kaç ürün, kaç hata, kaç kategori eşleşmesi bekliyor.
 */
class ImportDryRunCommand extends Command
{
    protected $signature = 'import:dry-run {feed : supplier_feeds.id} {--sample=1 : örnek normalize ürün sayısı}';

    protected $description = 'Feed\'i indirip yazmadan rapor ver';

    public function handle(FeedDownloader $downloader, StreamingXmlParser $parser): int
    {
        $feed = SupplierFeed::with('supplier')->findOrFail($this->argument('feed'));
        $adapter = new MappingAdapter($feed->mapping);

        $this->info("İndiriliyor: {$feed->supplier->name}");
        $result = $downloader->download($feed, ImportType::Stock); // koşulsuz indir
        $this->line(sprintf('%.1f MB', $result->bytes / 1048576));

        $known = SupplierOffer::where('supplier_id', $feed->supplier_id)->pluck('supplier_sku')->flip();
        $mapped = CategoryMap::where('supplier_id', $feed->supplier_id)->whereNotNull('category_id')->pluck('source_path')->flip();

        $c = ['items' => 0, 'variants' => 0, 'valid' => 0, 'new_offers' => 0, 'with_gtin' => 0, 'stock_below_2' => 0];
        $errors = [];
        $paths = [];
        $samples = [];

        try {
            foreach ($parser->items($result->localPath, $adapter->itemElement()) as $xml) {
                $c['items']++;
                try {
                    $item = $adapter->adapt(StreamingXmlParser::toElement($xml));
                } catch (InvalidFeedItem $e) {
                    $errors[$e->errorCode] = ($errors[$e->errorCode] ?? 0) + 1;

                    continue;
                }
                $c['valid']++;
                $paths[$item->categoryPath ?? '(yok)'] = true;
                foreach ($item->variants as $v) {
                    $c['variants']++;
                    $c['new_offers'] += isset($known[$v->supplierSku]) ? 0 : 1;
                    $c['with_gtin'] += $v->gtin ? 1 : 0;
                    $c['stock_below_2'] += $v->stock < 2 ? 1 : 0;
                }
                if (count($samples) < (int) $this->option('sample')) {
                    $samples[] = $item->toArray();
                }
            }
        } finally {
            @unlink($result->localPath);
        }

        $unmapped = count(array_diff_key($paths, $mapped));
        $this->table(['Metrik', 'Değer'], [
            ['Ürün', $c['items']],
            ['Geçerli ürün', $c['valid']],
            ['Varyant (teklif)', $c['variants']],
            ['Yeni teklif', $c['new_offers']],
            ['Geçerli GTIN\'li varyant', $c['with_gtin']],
            ['Stok < 2 varyant', $c['stock_below_2']],
            ['Kaynak kategori', count($paths)],
            ['Eşleşme bekleyen kategori', $unmapped],
        ]);
        if ($errors) {
            $this->warn('Hatalar:');
            $this->table(['Kod', 'Adet'], collect($errors)->map(fn ($n, $k) => [$k, $n])->values());
        }
        foreach ($samples as $s) {
            $s['description'] = mb_substr((string) $s['description'], 0, 120).'…';
            $this->line(json_encode($s, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }

        return self::SUCCESS;
    }
}
