<?php

namespace Tests\Feature\Import;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductImage;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Import\Enums\ImportStatus;
use App\Domain\Import\Enums\ImportType;
use App\Domain\Import\Models\ImportRun;
use App\Domain\Import\Services\ImportRunner;
use App\Domain\Pricing\Models\PriceRule;
use App\Domain\Supply\Models\AttributeMap;
use App\Domain\Supply\Models\CategoryMap;
use App\Domain\Supply\Models\Supplier;
use App\Domain\Supply\Models\SupplierFeed;
use App\Domain\Supply\Models\SupplierOffer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FeedImportTest extends TestCase
{
    use RefreshDatabase;

    private string $feedFile;

    private SupplierFeed $feed;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('feeds');
        config(['import.chunk_size' => 5, 'pricing.pos_rate' => '0.03', 'pricing.shipping_cost' => '75.00']);
        PriceRule::create(['scope' => 'global', 'margin_percent' => 20, 'min_margin_amount' => 60, 'rounding' => 'x.90']);

        $this->feedFile = tempnam(sys_get_temp_dir(), 'feed_').'.xml';
        copy(base_path('tests/Fixtures/feeds/netafast.xml'), $this->feedFile);

        $supplier = Supplier::create(['name' => 'Hepsibayi', 'sla_hours' => 48]);
        $this->feed = $supplier->feeds()->create([
            'url' => 'file://'.$this->feedFile,
            'mapping' => config('feed_presets.netafast.mapping'),
        ]);
    }

    protected function tearDown(): void
    {
        @unlink($this->feedFile);
        parent::tearDown();
    }

    private function import(ImportType $type = ImportType::Full): ImportRun
    {
        $run = app(ImportRunner::class)->start($this->feed, $type);
        $this->assertNotNull($run);

        return $run->fresh();
    }

    /** Feed'den ürünleri çıkar (tedarikçi ürünü kaldırdı senaryosu) */
    private function keepFirstProducts(int $n): void
    {
        $doc = new \DOMDocument;
        $doc->load($this->feedFile);
        $products = iterator_to_array($doc->getElementsByTagName('product'));
        foreach (array_slice($products, $n) as $p) {
            $p->parentNode->removeChild($p);
        }
        $doc->save($this->feedFile);
    }

    private function editFeed(callable $fn): void
    {
        file_put_contents($this->feedFile, $fn(file_get_contents($this->feedFile)));
    }

    public function test_full_import_creates_catalog(): void
    {
        $run = $this->import();

        $this->assertSame(ImportStatus::Completed, $run->status);
        $this->assertSame(22, $run->stats['items']);
        $this->assertSame(22, $run->stats['processed']);
        $this->assertSame(22, $run->stats['products_created']);
        $this->assertSame(5, $run->stats['chunks']);
        $this->assertArrayNotHasKey('errors', $run->stats);
        $this->assertNotNull($run->archive_path);
        Storage::disk('feeds')->assertExists($run->archive_path);

        $offers = SupplierOffer::count();
        $this->assertSame($offers, $run->stats['created']);
        $this->assertSame($offers, ProductVariant::count(), 'Her teklif kendi varyantı');
        $this->assertSame(22, Product::count());

        // Tedarikçi metni olduğu gibi yayınlanmaz: hepsi taslak
        $this->assertSame(22, Product::where('status', ProductStatus::Draft)->count());

        // Kategori eşleşmesi bekleyenler admin listesine düştü
        $this->assertGreaterThan(0, CategoryMap::whereNull('category_id')->count());
        $this->assertSame(0, SupplierOffer::whereNull('category_map_id')->count(), 'teklif kaynak kategorisini bilir');
        $this->assertGreaterThan(0, ProductImage::count(), 'görseller indirme kuyruğunda');
        $this->assertSame(ProductImage::count(), $run->stats['images_queued']);
        $this->assertTrue(AttributeMap::where('source_key', 'beden')->where('source_value', 'M')->exists(), 'görülen değerler eşleştirme ekranına düşer');
        $this->assertSame(0, SupplierOffer::whereHas('variant', fn ($q) => $q->whereRaw("options <> '{}'::jsonb"))->whereNull('source_options')->count(), 'ham seçenek saklanır');

        $tayt = Product::whereHas('variants.offers', fn ($q) => $q->where('parent_sku', 'HS6701-9187'))->first();
        $this->assertSame(4, $tayt->variants()->count());
        $this->assertSame(['renk' => 'Renkli', 'beden' => 'M'], $tayt->variants()->orderBy('id')->skip(1)->first()->options);
        $this->assertStringStartsWith('GB', $tayt->variants->first()->sku);
    }

    public function test_variant_prices_and_safety_rules(): void
    {
        $this->import();

        // Stoklu teklif → varyant aktif, fiyat = kural uygulanmış
        $offer = SupplierOffer::where('supplier_sku', 'HS6351-5785')->first();
        $variant = $offer->variant;
        $this->assertTrue($variant->is_active);
        $this->assertSame('7603.90', (string) $variant->price); // 6336.20 × 1.2 = 7603.44 → 7603.90
        $this->assertSame(499, $variant->stock_cached);

        // Stok < 2 → hayalet stok koruması: satışa kapalı
        $low = SupplierOffer::where('stock', '<', 2)->with('variant')->get();
        $this->assertNotEmpty($low);
        foreach ($low as $o) {
            $this->assertFalse($o->variant->is_active, "{$o->supplier_sku} kapalı olmalı");
        }
    }

    public function test_rerun_is_idempotent(): void
    {
        $this->import();
        $counts = [Product::count(), ProductVariant::count(), SupplierOffer::count()];

        $run2 = $this->import();

        $this->assertSame(ImportStatus::Completed, $run2->status);
        $this->assertSame($counts, [Product::count(), ProductVariant::count(), SupplierOffer::count()]);
        $this->assertSame($counts[2], $run2->stats['updated']);
        $this->assertArrayNotHasKey('created', $run2->stats);
        $this->assertSame(0, $run2->stats['deactivated']);
        $this->assertArrayNotHasKey('images_queued', $run2->stats, 'değişmeyen görsel yeniden indirilmez');
    }

    public function test_items_missing_from_feed_are_deactivated(): void
    {
        $this->import();
        $before = SupplierOffer::where('is_active', true)->count();

        $this->keepFirstProducts(20); // 2 ürün çıktı (≈%9 düşüş, eşik altında)
        $run = $this->import();

        $this->assertSame(ImportStatus::Completed, $run->status);
        $this->assertGreaterThan(0, $run->stats['deactivated']);
        $this->assertSame($before - $run->stats['deactivated'], SupplierOffer::where('is_active', true)->count());

        // Kapanan teklifin varyantı da satıştan kalktı
        $gone = SupplierOffer::where('is_active', false)->with('variant')->first();
        $this->assertFalse($gone->variant->is_active);
    }

    public function test_kill_switch_blocks_mass_deactivation(): void
    {
        $this->import();
        $active = SupplierOffer::where('is_active', true)->count();

        $this->keepFirstProducts(5); // büyük düşüş (tedarikçi feed'i yarım döndü)
        $run = $this->import();

        $this->assertSame(ImportStatus::NeedsReview, $run->status);
        $this->assertSame(1, $run->stats['kill_switch']);
        $this->assertSame($active, SupplierOffer::where('is_active', true)->count(), 'Hiçbir teklif kapatılmamalı');
        $this->assertStringContainsString('Deaktivasyon uygulanmadı', $run->error_message);
    }

    public function test_price_jump_takes_offer_off_sale(): void
    {
        $this->import();
        $this->editFeed(fn ($x) => str_replace('<sale_price>6336.2</sale_price>', '<sale_price>1999.00</sale_price>', $x));

        $run = $this->import();

        $offer = SupplierOffer::where('supplier_sku', 'HS6351-5785')->first();
        $this->assertSame('price_jump', $offer->review_reason);
        $this->assertSame('1999.00', (string) $offer->cost_price);
        $this->assertFalse($offer->variant->fresh()->is_active);
        $this->assertSame(1, $run->stats['price_jumps']);
    }

    public function test_stock_sync_updates_existing_only(): void
    {
        $this->import();
        $products = Product::count();
        $this->editFeed(fn ($x) => str_replace('<stock>499</stock>', '<stock>3</stock>', $x));
        // Feed'e yeni ürün ekle: stok senkronu açmamalı
        $this->editFeed(fn ($x) => str_replace('</products>',
            '<product><title>Yeni</title><stock_code>NEW-1</stock_code><barcode>x</barcode><brand>x</brand><category>A</category><stock>9</stock><sale_price>10</sale_price><currency>TL</currency><tax>20</tax></product></products>', $x));

        $run = $this->import(ImportType::Stock);

        $this->assertSame(ImportStatus::Completed, $run->status);
        $this->assertSame(1, $run->stats['skipped']);
        $this->assertSame($products, Product::count());
        $this->assertSame(3, SupplierOffer::where('supplier_sku', 'HS6351-5785')->value('stock'));
        $this->assertSame(3, SupplierOffer::where('supplier_sku', 'HS6351-5785')->first()->variant->stock_cached);
    }

    public function test_category_mapping_is_applied_on_next_run(): void
    {
        $this->import();
        $cat = Category::create(['name' => 'Projeksiyon']);
        CategoryMap::where('source_path', 'Projeksiyon')->update(['category_id' => $cat->id]);

        $this->import();

        $product = SupplierOffer::where('supplier_sku', 'HS6351-5785')->first()->variant->product;
        $this->assertSame($cat->id, $product->category_id);
    }

    public function test_adopt_categories_creates_and_maps_on_import(): void
    {
        $this->feed->supplier->update(['adopt_categories' => true]);
        $this->import();

        $this->assertSame(0, CategoryMap::whereNull('category_id')->count());
        $this->assertSame(0, Product::whereNull('category_id')->count());
        $product = SupplierOffer::where('supplier_sku', 'HS6351-5785')->first()->variant->product;
        $this->assertSame('Projeksiyon', $product->category->breadcrumb());
    }

    public function test_concurrent_run_on_same_feed_is_refused(): void
    {
        ImportRun::create(['supplier_feed_id' => $this->feed->id, 'type' => ImportType::Full, 'status' => ImportStatus::Running]);

        $this->assertNull(app(ImportRunner::class)->start($this->feed, ImportType::Stock));
    }

    public function test_download_failure_marks_run_failed(): void
    {
        $this->feed->update(['url' => 'file:///olmayan/dosya.xml']);

        try {
            app(ImportRunner::class)->start($this->feed, ImportType::Full);
        } catch (\Throwable) {
            // sync kuyrukta istisna yukarı taşınır; failed() run'ı işaretler
        }

        $run = ImportRun::latest('id')->first();
        $this->assertSame(ImportStatus::Failed, $run->status);
        $this->assertStringContainsString('Dosya okunamadı', $run->error_message);
    }

    public function test_invalid_items_are_logged_and_import_continues(): void
    {
        $this->editFeed(fn ($x) => str_replace('<sale_price>6336.2</sale_price>', '<sale_price>0</sale_price>', $x));

        $run = $this->import();

        $this->assertSame(ImportStatus::Completed, $run->status);
        $this->assertSame(1, $run->stats['errors']);
        $this->assertSame(21, $run->stats['processed']);
        $error = $run->errors()->first();
        $this->assertSame('invalid_price', $error->code);
        $this->assertSame('HS6351-5785', $error->supplier_sku);
    }

    public function test_second_supplier_with_same_gtin_joins_existing_variant(): void
    {
        $demo = Supplier::create(['name' => 'Demo', 'sla_hours' => 12]);
        $a = $demo->feeds()->create(['url' => 'file://'.base_path('tests/Fixtures/feeds/demo-supplier.xml'),
            'mapping' => config('feed_presets.generic_tr.mapping')]);
        app(ImportRunner::class)->start($a, ImportType::Full);

        $other = Supplier::create(['name' => 'Rakip', 'sla_hours' => 24]);
        $file = tempnam(sys_get_temp_dir(), 'f2_');
        file_put_contents($file, str_replace(['DMO-', '89,90'], ['RKP-', '79,90'], file_get_contents(base_path('tests/Fixtures/feeds/demo-supplier.xml'))));
        $b = $other->feeds()->create(['url' => 'file://'.$file, 'mapping' => config('feed_presets.generic_tr.mapping')]);
        app(ImportRunner::class)->start($b, ImportType::Full);
        @unlink($file);

        $variant = ProductVariant::where('gtin', '8690000000012')->sole();
        $this->assertSame(2, $variant->offers()->count(), 'Aynı barkod → tek varyant, iki teklif');

        // Ucuz teklif kazanır: 79.90 × 1.2 → taban fiyat; her iki teklif de aynı tabana düşebilir, SLA kısa olan seçilir
        $this->assertTrue($variant->is_active);
    }
}
