<?php

namespace Tests\Feature\Catalog;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Brand;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Services\VariantRecalculator;
use App\Domain\Pricing\Models\PriceRule;
use App\Domain\Supply\Models\Supplier;
use App\Domain\Supply\Models\SupplierOffer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Scout\EngineManager;
use Laravel\Scout\Engines\NullEngine;
use Tests\TestCase;

class ProductSearchTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<int> indexe gönderilen ürün id'leri */
    public static array $indexed = [];

    protected function setUp(): void
    {
        parent::setUp();
        self::$indexed = [];
        app(EngineManager::class)->extend('recording', fn () => new class extends NullEngine
        {
            public function update($models)
            {
                foreach ($models as $m) {
                    ProductSearchTest::$indexed[] = $m->id;
                }
            }
        });
        config(['scout.driver' => 'recording']);
    }

    public function test_document_has_facets(): void
    {
        $cat = Category::findOrCreatePath('Elektronik > Telefon Aksesuarları > Kılıf');
        $p = Product::create([
            'title' => 'iPhone 15 Silikon Kılıf', 'brand_id' => Brand::create(['name' => 'Ttec'])->id,
            'category_id' => $cat->id, 'gtin' => '8690000000012', 'status' => ProductStatus::Active,
        ]);
        $p->variants()->create(['sku' => 'A', 'options' => ['renk' => 'Siyah'], 'price' => 249.9, 'stock_cached' => 5, 'is_active' => true]);
        $p->variants()->create(['sku' => 'B', 'options' => ['renk' => 'Mavi'], 'price' => 199.9, 'stock_cached' => 0, 'is_active' => true]);
        $p->variants()->create(['sku' => 'C', 'options' => ['renk' => 'Kırmızı'], 'price' => 99, 'stock_cached' => 0, 'is_active' => false]);

        $doc = $p->fresh()->toSearchableArray();

        $this->assertSame('Ttec', $doc['brand']);
        $this->assertSame('Elektronik > Telefon Aksesuarları > Kılıf', $doc['category']);
        $this->assertCount(3, $doc['category_ids'], 'üst kategorilerle filtrelenebilir');
        $this->assertSame($cat->id, end($doc['category_ids']));
        $this->assertSame(199.9, $doc['price_min'], 'kapalı varyant fiyata girmez');
        $this->assertSame(249.9, $doc['price_max']);
        $this->assertTrue($doc['in_stock']);
        $this->assertSame(['Siyah', 'Mavi'], $doc['colors']);
        $this->assertSame('active', $doc['status']);
        $this->assertStringEndsWith("-p-{$p->id}", $doc['url']);

        $this->assertFalse((new Product(['status' => ProductStatus::Passive]))->shouldBeSearchable());
    }

    public function test_price_recalculation_reindexes_products(): void
    {
        config(['pricing.pos_rate' => '0.03', 'pricing.shipping_cost' => '75.00']);
        PriceRule::create(['scope' => 'global', 'margin_percent' => 20, 'min_margin_amount' => 60, 'rounding' => 'x.90']);
        $supplier = Supplier::create(['name' => 'T']);
        $p = Product::create(['title' => 'Kablo']);
        $v = $p->variants()->create(['sku' => 'A']);
        SupplierOffer::create([
            'supplier_id' => $supplier->id, 'variant_id' => $v->id, 'supplier_sku' => 'S1',
            'cost_price' => 100, 'stock' => 10, 'last_seen_at' => now(), 'is_active' => true,
        ]);
        self::$indexed = [];

        app(VariantRecalculator::class)->recalculate([$v->id]);

        $this->assertContains($p->id, self::$indexed);
        $this->assertTrue($p->fresh()->toSearchableArray()['in_stock']);
    }

    public function test_index_settings_cover_document_fields(): void
    {
        $settings = config('scout.meilisearch.index-settings.products');
        $doc = array_keys((new Product(['title' => 'x']))->toSearchableArray());

        foreach (['searchableAttributes', 'filterableAttributes', 'sortableAttributes'] as $k) {
            $this->assertEmpty(array_diff($settings[$k], $doc), "{$k} belgede olmayan alan içeriyor");
        }
    }
}
