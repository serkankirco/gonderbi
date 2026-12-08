<?php

namespace Tests\Feature\Catalog;

use App\Domain\Catalog\Ai\ClaudeContentRewriter;
use App\Domain\Catalog\Ai\ContentRewriter;
use App\Domain\Catalog\Enums\ContentSource;
use App\Domain\Catalog\Models\Brand;
use App\Domain\Catalog\Models\Product;
use App\Filament\Resources\ContentRewrites\Pages\ListContentRewrites;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ContentRewriteTest extends TestCase
{
    use RefreshDatabase;

    public static array $calls = [];

    protected function setUp(): void
    {
        parent::setUp();
        self::$calls = [];
        config(['services.anthropic.key' => 'test', 'import.queue_connection' => 'sync']);
        $this->app->instance(ContentRewriter::class, new class implements ContentRewriter
        {
            public function rewrite(array $products, string $model): array
            {
                ContentRewriteTest::$calls[] = compact('products', 'model');

                return collect($products)->mapWithKeys(fn ($p) => [$p['id'] => [
                    'title' => "Yeni {$p['title']}", 'description' => '<p>Özgün açıklama metni burada yer alıyor ve yeterince uzun.</p>',
                    'seo_title' => 'SEO', 'seo_description' => 'SEO açıklama',
                ]])->all();
            }
        });
    }

    private function product(string $title, int $stock = 5, array $extra = []): Product
    {
        $p = Product::create(['title' => $title, 'description' => 'Tedarikçi <b>metni</b>', 'brand_id' => Brand::firstOrCreate(['name' => 'Hoco'])->id] + $extra);
        $p->variants()->create(['sku' => 'S'.$p->id, 'options' => ['renk' => 'Siyah'], 'is_active' => $stock > 0, 'stock_cached' => $stock, 'price' => 100]);

        return $p;
    }

    public function test_command_creates_drafts_without_touching_live_text(): void
    {
        $a = $this->product('HOCO KILIF');
        $b = $this->product('Stoksuz', 0);
        $c = $this->product('Elle yazılmış', 5, ['content_source' => ContentSource::Manual]);

        $this->artisan('catalog:rewrite-content', ['--limit' => 10, '--model' => 'claude-sonnet-5-5'])->assertSuccessful();

        $this->assertCount(1, self::$calls, 'sadece stoklu + tedarikçi metinli ürün');
        $this->assertSame('claude-sonnet-5-5', self::$calls[0]['model']);
        $input = self::$calls[0]['products'][0];
        $this->assertSame(['id' => $a->id, 'brand' => 'Hoco', 'description' => 'Tedarikçi metni', 'options' => ['renk' => ['Siyah']]],
            array_intersect_key($input, array_flip(['id', 'brand', 'description', 'options'])));

        $a->refresh();
        $this->assertSame('HOCO KILIF', $a->title, 'onaysız yayındaki metin değişmez');
        $this->assertSame('ready', $a->rewrite_status);
        $this->assertSame('Yeni HOCO KILIF', $a->rewrite['title']);
        $this->assertSame('claude-sonnet-5-5', $a->rewrite['model']);
        $this->assertNull($b->fresh()->rewrite_status);
        $this->assertNull($c->fresh()->rewrite_status);

        // Tekrar çalışınca aynı ürün yeniden yazılmaz
        $this->artisan('catalog:rewrite-content')->assertSuccessful();
        $this->assertCount(1, self::$calls);
    }

    public function test_approve_and_reject_in_panel(): void
    {
        $a = $this->product('A');
        $b = $this->product('B');
        $this->artisan('catalog:rewrite-content')->assertSuccessful();

        $this->seed(RoleSeeder::class);
        $this->actingAs(tap(User::factory()->create())->assignRole('icerik'));

        Livewire::test(ListContentRewrites::class)
            ->assertCanSeeTableRecords([$a, $b])
            ->callAction(TestAction::make('compare')->table($a)) // karşılaştırma modalından onay
            ->callAction(TestAction::make('reject')->table($b));

        $a->refresh();
        $this->assertSame('Yeni A', $a->title);
        $this->assertSame('yeni-a', $a->slug, 'taslak ürünün adresi yeni başlıktan');
        $this->assertSame('SEO', $a->seo_title);
        $this->assertSame(ContentSource::Ai, $a->content_source);
        $this->assertSame('applied', $a->rewrite_status);

        $this->assertSame('B', $b->fresh()->title);
        $this->assertSame('rejected', $b->fresh()->rewrite_status);
    }

    public function test_normalize_sanitizes_model_output(): void
    {
        $out = ClaudeContentRewriter::normalize([
            ['product_id' => 1, 'title' => " Başlık\n<b>kalın</b> ", 'description' => '<p onclick="x()">Uzun yeterli açıklama metni burada duruyor tamam.</p><script>alert(1)</script><a href="http://x">link</a>', 'seo_title' => 's', 'seo_description' => 'd'],
            ['product_id' => 2, 'title' => 'Kısa', 'description' => '<p>az</p>', 'seo_title' => '', 'seo_description' => ''],
            ['product_id' => 99, 'title' => 'Yabancı', 'description' => str_repeat('x', 100), 'seo_title' => '', 'seo_description' => ''],
        ], [1, 2]);

        $this->assertSame([1], array_keys($out));
        $this->assertSame('Başlık kalın', $out[1]['title']);
        $this->assertSame('<p>Uzun yeterli açıklama metni burada duruyor tamam.</p>alert(1)link', $out[1]['description']);
    }
}
