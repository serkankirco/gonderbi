<?php

namespace Tests\Feature\Api;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\ProductImage;
use App\Domain\Supply\Models\Supplier;
use App\Domain\Supply\Models\SupplierOffer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductDetailApiTest extends TestCase
{
    use ApiTestHelpers, RefreshDatabase;

    public function test_draft_and_missing_return_404(): void
    {
        $draft = $this->makeProduct('Taslak', ['status' => ProductStatus::Draft]);

        $this->getJson("/api/v1/products/{$draft->id}")->assertNotFound();
        $this->getJson('/api/v1/products/999999')->assertNotFound();
        $this->getJson('/api/v1/products/abc')->assertNotFound();
    }

    public function test_detail_shape_and_no_internal_fields(): void
    {
        $cat = $this->category('Elektronik > Kulaklık');
        $p = $this->makeProduct('Soundix SX-700', [
            'category_id' => $cat->id, 'brand_id' => $this->brand('Soundix')->id,
            'attributes' => ['Bağlantı' => 'Bluetooth 5.3'], 'seo_title' => 'SEO başlık',
        ], [
            ['price' => '1249.90', 'compare' => '1499.90', 'stock' => 5, 'options' => ['renk' => 'Siyah', 'beden' => 'Standart']],
            ['price' => '1299.90', 'stock' => 0, 'options' => ['renk' => 'Beyaz', 'beden' => 'Standart']],
            ['price' => '999.00', 'stock' => 9, 'options' => ['renk' => 'Kırmızı'], 'active' => false],
        ]);
        $supplier = Supplier::create(['name' => 'Gizli Tedarikçi']);
        SupplierOffer::create(['supplier_id' => $supplier->id, 'variant_id' => $p->variants->first()->id,
            'supplier_sku' => 'GIZLI-1', 'cost_price' => 700, 'stock' => 5]);

        $res = $this->getJson("/api/v1/products/{$p->id}")->assertOk()
            ->assertHeader('Cache-Control', 'public, s-maxage=60');
        $json = $res->getContent();
        foreach (['supplier', 'GIZLI', 'cost_price', 'content_source', 'Gizli'] as $f) {
            $this->assertStringNotContainsString($f, $json);
        }

        $res->assertJsonPath('data.title', 'Soundix SX-700')
            ->assertJsonPath('data.url', $p->urlPath())
            ->assertJsonPath('data.brand.name', 'Soundix')
            ->assertJsonPath('data.breadcrumb', [
                ['name' => 'Elektronik', 'url' => '/elektronik-c-'.$cat->parent_id],
                ['name' => 'Kulaklık', 'url' => '/kulaklik-c-'.$cat->id],
            ])
            ->assertJsonCount(2, 'data.variants')
            ->assertJsonPath('data.variants.0.price', '1249.90')
            ->assertJsonPath('data.variants.0.compare_at_price', '1499.90')
            ->assertJsonPath('data.variants.0.in_stock', true)
            ->assertJsonPath('data.variants.1.in_stock', false)
            ->assertJsonPath('data.options.renk', ['Siyah', 'Beyaz'])
            ->assertJsonPath('data.options.beden', ['Standart'])
            ->assertJsonPath('data.price_min', '1249.90')
            ->assertJsonPath('data.in_stock', true)
            ->assertJsonPath('data.attributes', ['Bağlantı' => 'Bluetooth 5.3'])
            ->assertJsonPath('data.shipping', ['free' => false, 'threshold' => '1500.00'])
            ->assertJsonPath('data.seo.title', 'SEO başlık')
            ->assertJsonPath('data.seo.description', 'Soundix SX-700 açıklama');
    }

    public function test_out_of_stock_product_is_200(): void
    {
        $p = $this->makeProduct('Tükenmiş', [], [['price' => 100, 'stock' => 0]]);

        $this->getJson("/api/v1/products/{$p->id}")->assertOk()->assertJsonPath('data.in_stock', false);
    }

    public function test_product_without_category_or_images(): void
    {
        $p = $this->makeProduct('Kategorisiz');
        ProductImage::create(['product_id' => $p->id, 'source_url' => 'https://x.test/a.jpg', 'source_hash' => 'h1', 'position' => 0, 'status' => ProductImage::PENDING]);

        $this->getJson("/api/v1/products/{$p->id}")->assertOk()
            ->assertJsonPath('data.url', "/urun/kategorisiz-p-{$p->id}")
            ->assertJsonPath('data.breadcrumb', [])
            ->assertJsonPath('data.images', []);
    }

    public function test_images_only_processed(): void
    {
        $p = $this->makeProduct('Görselli');
        ProductImage::create(['product_id' => $p->id, 'source_url' => 'https://x.test/a.jpg', 'source_hash' => 'h1', 'position' => 0,
            'status' => ProductImage::DONE, 'checksum' => str_repeat('a', 64)]);

        $res = $this->getJson("/api/v1/products/{$p->id}")->assertOk()->assertJsonCount(1, 'data.images');
        $this->assertStringEndsWith('_thumb.webp', $res->json('data.images.0.thumb'));
        $this->assertStringEndsWith(str_repeat('a', 64).'.webp', $res->json('data.images.0.main'));
    }

    public function test_dispatch_days_from_supplier_sla(): void
    {
        $p = $this->makeProduct('SLA');
        $v = $p->variants->first();
        $slow = Supplier::create(['name' => 'Yavaş', 'sla_hours' => 72]);
        $fast = Supplier::create(['name' => 'Hızlı', 'sla_hours' => 30]);
        SupplierOffer::create(['supplier_id' => $slow->id, 'variant_id' => $v->id, 'supplier_sku' => 'S1', 'cost_price' => 10, 'stock' => 5]);
        SupplierOffer::create(['supplier_id' => $fast->id, 'variant_id' => $v->id, 'supplier_sku' => 'F1', 'cost_price' => 10, 'stock' => 5]);

        $this->getJson("/api/v1/products/{$p->id}")->assertJsonPath('data.dispatch_days', 2);

        $fast->update(['sla_hours' => 24]);
        $this->getJson("/api/v1/products/{$p->id}")->assertJsonPath('data.dispatch_days', 1);

        $bare = $this->makeProduct('Teklifsiz');
        $this->getJson("/api/v1/products/{$bare->id}")->assertJsonPath('data.dispatch_days', 2);
    }

    public function test_related_excludes_self_and_inactive(): void
    {
        $cat = $this->category('Ses');
        $p = $this->makeProduct('Ana', ['category_id' => $cat->id]);
        $this->makeProduct('Benzer', ['category_id' => $cat->id]);
        $this->makeProduct('Stoksuz benzer', ['category_id' => $cat->id], [['stock' => 0]]);
        $this->makeProduct('Taslak benzer', ['category_id' => $cat->id, 'status' => ProductStatus::Draft]);
        $this->makeProduct('Başka kategori', ['category_id' => $this->category('Giyim')->id]);

        $res = $this->getJson("/api/v1/products/{$p->id}")->assertOk();
        $this->assertSame(['Benzer'], array_column($res->json('data.related'), 'title'));
    }
}
