<?php

namespace Tests\Feature\Api;

use App\Domain\Catalog\Enums\ProductStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogEndpointsTest extends TestCase
{
    use ApiTestHelpers, RefreshDatabase;

    public function test_category_tree_hides_empty_branches(): void
    {
        $leaf = $this->category('Elektronik > Ses > Kulaklık');
        $this->category('Elektronik > Boş Dal');
        $this->category('Giyim > Tişört');
        $draftOnly = $this->category('Ev > Mutfak');
        $this->makeProduct('K', ['category_id' => $leaf->id]);
        $this->makeProduct('T', ['category_id' => $draftOnly->id, 'status' => ProductStatus::Draft]);

        $res = $this->getJson('/api/v1/categories')->assertOk()->assertHeader('Cache-Control', 'public, s-maxage=60');
        $res->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Elektronik')
            ->assertJsonPath('data.0.url', '/elektronik-c-'.$leaf->parent->parent_id)
            ->assertJsonCount(1, 'data.0.children')
            ->assertJsonPath('data.0.children.0.name', 'Ses')
            ->assertJsonPath('data.0.children.0.children.0.name', 'Kulaklık')
            ->assertJsonPath('data.0.children.0.children.0.children', []);
    }

    public function test_category_show_and_404_for_inactive(): void
    {
        $leaf = $this->category('Elektronik > Kulaklık');
        $this->makeProduct('K', ['category_id' => $leaf->id]);

        $this->getJson("/api/v1/categories/{$leaf->id}")->assertOk()
            ->assertJsonPath('data.name', 'Kulaklık')
            ->assertJsonPath('data.url', "/kulaklik-c-{$leaf->id}")
            ->assertJsonPath('data.breadcrumb.0.name', 'Elektronik')
            ->assertJsonCount(2, 'data.breadcrumb');

        $leaf->update(['is_active' => false]);
        $this->getJson("/api/v1/categories/{$leaf->id}")->assertNotFound();
        $this->getJson('/api/v1/categories/999999')->assertNotFound();
    }

    public function test_home_sections_skip_empty_deals(): void
    {
        $cat = $this->category('Elektronik');
        $this->makeProduct('Yeni', ['category_id' => $cat->id]);
        $this->makeProduct('Stoksuz', ['category_id' => $cat->id], [['stock' => 0]]);

        $res = $this->getJson('/api/v1/home')->assertOk();
        $res->assertJsonCount(1, 'sections')
            ->assertJsonPath('sections.0.key', 'new')
            ->assertJsonPath('sections.0.title', 'Yeni gelenler')
            ->assertJsonPath('categories.0.name', 'Elektronik');
        $this->assertSame(['Yeni'], array_column($res->json('sections.0.products'), 'title'));

        $this->makeProduct('İndirimli', ['category_id' => $cat->id], [['price' => 80, 'compare' => 100]]);
        $res = $this->getJson('/api/v1/home')->assertOk()->assertJsonCount(2, 'sections');
        $res->assertJsonPath('sections.1.key', 'deals')->assertJsonPath('sections.1.products.0.title', 'İndirimli');
    }

    public function test_suggest_min_length_and_shape(): void
    {
        $cat = $this->category('Ses > Kulaklık');
        $this->makeProduct('Kablosuz Kulaklık', ['category_id' => $cat->id]);

        $this->getJson('/api/v1/search/suggest?q=k')->assertOk()->assertExactJson(['products' => [], 'categories' => []]);
        $this->getJson('/api/v1/search/suggest?q[]=x')->assertOk()->assertExactJson(['products' => [], 'categories' => []]);

        $this->getJson('/api/v1/search/suggest?q=kulak')->assertOk()
            ->assertJsonPath('products.0.title', 'Kablosuz Kulaklık')
            ->assertJsonPath('categories.0', ['name' => 'Kulaklık', 'url' => "/kulaklik-c-{$cat->id}"]);
    }

    public function test_sitemap_lists_only_active(): void
    {
        $cat = $this->category('Ses');
        $p = $this->makeProduct('Aktif', ['category_id' => $cat->id]);
        $this->makeProduct('Taslak', ['status' => ProductStatus::Draft]);

        $this->getJson('/api/v1/sitemap/products')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.url', $p->urlPath())
            ->assertJsonPath('meta.last_page', 1);
        $this->getJson('/api/v1/sitemap/categories')->assertOk()
            ->assertJsonPath('data', [['url' => "/ses-c-{$cat->id}"]]);
    }
}
