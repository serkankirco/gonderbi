<?php

namespace Tests\Feature\Api;

use App\Domain\Catalog\Enums\ProductStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductSearchApiTest extends TestCase
{
    use ApiTestHelpers, RefreshDatabase;

    public function test_lists_only_active_products(): void
    {
        $this->makeProduct('Aktif Kulaklık');
        $this->makeProduct('Taslak Kulaklık', ['status' => ProductStatus::Draft]);
        $this->makeProduct('Pasif Kulaklık', ['status' => ProductStatus::Passive]);

        $this->getJson('/api/v1/products')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Aktif Kulaklık');
    }

    public function test_card_has_no_internal_fields(): void
    {
        $this->makeProduct('Kulaklık', ['brand_id' => $this->brand('Soundix')->id], [['price' => '1249.90', 'stock' => 5]]);

        $res = $this->getJson('/api/v1/products')->assertOk();
        $json = $res->getContent();
        foreach (['cost_price', 'supplier', 'content_source', 'rewrite'] as $f) {
            $this->assertStringNotContainsString($f, $json);
        }
        $res->assertJsonPath('data.0.price_min', '1249.90')
            ->assertJsonPath('data.0.brand', 'Soundix')
            ->assertJsonStructure(['data' => [['id', 'title', 'brand', 'url', 'image', 'price_min', 'compare_at_price', 'in_stock', 'low_stock', 'free_shipping', 'colors_count']]]);
    }

    public function test_category_filter_includes_descendants(): void
    {
        $leaf = $this->category('Elektronik > Ses > Kulaklık');
        $root = $leaf->parent->parent;
        $this->makeProduct('Alt kategoride', ['category_id' => $leaf->id]);
        $this->makeProduct('Başka', ['category_id' => $this->category('Giyim')->id]);

        $this->getJson("/api/v1/products?category={$root->id}")
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'Alt kategoride');
    }

    public function test_brand_price_stock_filters_and_sort(): void
    {
        $a = $this->brand('A');
        $b = $this->brand('B');
        $this->makeProduct('A pahalı', ['brand_id' => $a->id], [['price' => 900]]);
        $this->makeProduct('A ucuz', ['brand_id' => $a->id], [['price' => 200]]);
        $this->makeProduct('A stoksuz', ['brand_id' => $a->id], [['price' => 300, 'stock' => 0]]);
        $this->makeProduct('A çok pahalı', ['brand_id' => $a->id], [['price' => 5000]]);
        $this->makeProduct('B', ['brand_id' => $b->id], [['price' => 250]]);

        $res = $this->getJson("/api/v1/products?brand[]={$a->id}&price_min=100&price_max=1000&in_stock=1&sort=price_asc")->assertOk();
        $this->assertSame(['A ucuz', 'A pahalı'], array_column($res->json('data'), 'title'));

        $res = $this->getJson('/api/v1/products?sort=price_desc')->assertOk();
        $this->assertSame('A çok pahalı', $res->json('data.0.title'));
    }

    public function test_facets_and_meta(): void
    {
        $a = $this->brand('Soundix');
        $this->makeProduct('1', ['brand_id' => $a->id], [['price' => 100, 'options' => ['renk' => 'Siyah']]]);
        $this->makeProduct('2', ['brand_id' => $a->id], [['price' => 300, 'options' => ['renk' => 'Beyaz', 'beden' => 'M']]]);
        $this->makeProduct('3', [], [['price' => 50]]);

        $res = $this->getJson('/api/v1/products?per_page=2')->assertOk();
        $res->assertJsonPath('facets.brands.0', ['id' => $a->id, 'name' => 'Soundix', 'count' => 2])
            ->assertJsonPath('facets.price.min', '50.00')
            ->assertJsonPath('facets.price.max', '300.00')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonPath('meta.per_page', 2);
        $this->assertEqualsCanonicalizing(['Siyah', 'Beyaz'], array_column($res->json('facets.colors'), 'value'));
        $this->assertSame([['value' => 'M', 'count' => 1]], $res->json('facets.sizes'));
    }

    public function test_search_text_and_page_two(): void
    {
        $this->makeProduct('Kablosuz Kulaklık');
        $this->makeProduct('Masa Lambası');

        $this->getJson('/api/v1/products?q=kulak')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/products?per_page=1&page=2')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('meta.page', 2);
    }

    public function test_garbage_params_are_ignored(): void
    {
        $this->makeProduct('X');

        $this->getJson('/api/v1/products?brand[]=abc&price_min=x&sort=drop&per_page=999&page=-3&category=foo&q[]=x&in_stock=yes')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.per_page', 48)
            ->assertJsonPath('meta.page', 1);
    }

    public function test_free_shipping_and_low_stock_flags(): void
    {
        $this->makeProduct('Pahalı', [], [['price' => '1500.00', 'stock' => 50]]);
        $this->makeProduct('Az', [], [['price' => 100, 'stock' => 2]]);

        $cards = collect($this->getJson('/api/v1/products')->json('data'))->keyBy('title');
        $this->assertTrue($cards['Pahalı']['free_shipping']);
        $this->assertFalse($cards['Pahalı']['low_stock']);
        $this->assertFalse($cards['Az']['free_shipping']);
        $this->assertTrue($cards['Az']['low_stock']);
    }

    public function test_compare_price_and_cache_header(): void
    {
        $this->makeProduct('İndirimli', [], [['price' => 80, 'compare' => 100], ['price' => 120, 'compare' => 150]]);

        $this->getJson('/api/v1/products')->assertOk()
            ->assertJsonPath('data.0.price_min', '80.00')
            ->assertJsonPath('data.0.compare_at_price', '100.00')
            ->assertHeader('Cache-Control', 'public, s-maxage=30');
    }
}
