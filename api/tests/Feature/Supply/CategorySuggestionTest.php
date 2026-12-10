<?php

namespace Tests\Feature\Supply;

use App\Domain\Catalog\Enums\ContentSource;
use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Supply\Ai\CategorySuggester;
use App\Domain\Supply\Ai\CategorySuggestion;
use App\Domain\Supply\Ai\ClaudeCategorySuggester;
use App\Domain\Supply\Jobs\SuggestCategoryMaps;
use App\Domain\Supply\Models\CategoryMap;
use App\Domain\Supply\Models\Supplier;
use App\Domain\Supply\Models\SupplierOffer;
use App\Filament\Resources\CategoryMaps\Pages\ListCategoryMaps;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CategorySuggestionTest extends TestCase
{
    use RefreshDatabase;

    private Supplier $supplier;

    /** @var list<array> sahte suggester'a gelen çağrılar */
    public static array $calls = [];

    protected function setUp(): void
    {
        parent::setUp();
        self::$calls = [];
        config(['import.queue_connection' => 'sync']);
        $this->supplier = Supplier::create(['name' => 'Hepsibayi']);
    }

    private function fakeSuggester(callable $answer): void
    {
        $this->app->instance(CategorySuggester::class, new class($answer) implements CategorySuggester
        {
            public function __construct(private $answer) {}

            public function suggest(array $items, array $categories, array $proposedPaths = []): array
            {
                CategorySuggestionTest::$calls[] = compact('items', 'categories', 'proposedPaths');

                return ($this->answer)($items, $categories);
            }
        });
    }

    private function productIn(CategoryMap $map, string $title, ?int $categoryId = null): Product
    {
        $p = Product::create([
            'title' => $title, 'category_id' => $categoryId,
            'status' => ProductStatus::Draft, 'content_source' => ContentSource::Supplier,
        ]);
        $v = $p->variants()->create(['sku' => 'GB'.$p->id]);
        SupplierOffer::create([
            'supplier_id' => $this->supplier->id, 'variant_id' => $v->id, 'category_map_id' => $map->id,
            'supplier_sku' => 'S'.$p->id, 'cost_price' => 10, 'stock' => 5,
        ]);

        return $p;
    }

    public function test_job_stores_suggestions_in_batches_with_samples(): void
    {
        $kulaklik = Category::findOrCreatePath('Elektronik > Ses > Kulaklık');
        $maps = collect(range(1, SuggestCategoryMaps::BATCH + 5))
            ->map(fn ($i) => CategoryMap::create(['supplier_id' => $this->supplier->id, 'source_path' => "Kat {$i}"]));
        $this->productIn($maps[0], 'Bluetooth Kulaklık X1');

        $this->fakeSuggester(fn ($items) => array_map(fn ($i) => $i['path'] === 'Kat 1'
            ? new CategorySuggestion($i['id'], $kulaklik->id, null, 0.93, 'Kulaklık ürünleri')
            : new CategorySuggestion($i['id'], null, 'Ev & Yaşam > Diğer', 0.4, 'Belirsiz'), $items));

        SuggestCategoryMaps::dispatch();

        $this->assertCount(2, self::$calls, 'iki parti, iş kendini yeniden kuyruğa attı');
        $this->assertSame(['Bluetooth Kulaklık X1'], self::$calls[0]['items'][0]['samples']);
        $this->assertSame('Elektronik > Ses > Kulaklık', self::$calls[0]['categories'][$kulaklik->id]);
        $this->assertSame(['Ev & Yaşam > Diğer'], self::$calls[1]['proposedPaths'], 'önceki yeni yollar tutarlılık için gönderilir');

        $first = $maps[0]->fresh();
        $this->assertSame($kulaklik->id, $first->suggested_category_id);
        $this->assertSame(0.93, $first->suggestion_confidence);
        $this->assertNull($first->category_id, 'öneri onaysız uygulanmaz');
        $this->assertSame(0, SuggestCategoryMaps::pendingQuery()->count());

        // Tekrar çalıştırınca önerilmiş olanlar sorulmaz
        SuggestCategoryMaps::dispatch();
        $this->assertCount(2, self::$calls);
    }

    public function test_accepting_new_path_creates_categories_and_updates_products(): void
    {
        $map = CategoryMap::create([
            'supplier_id' => $this->supplier->id, 'source_path' => 'KADIN > Bayan Yüzük',
            'suggested_path' => 'Takı > Kadın > Yüzük', 'suggestion_confidence' => 0.9, 'suggested_at' => now(),
        ]);
        $empty = $this->productIn($map, 'Gümüş Yüzük');
        $manual = Category::create(['name' => 'Elle']);
        $kept = $this->productIn($map, 'Elle seçilmiş', $manual->id);

        $this->seed(RoleSeeder::class);
        $this->actingAs(tap(User::factory()->create())->assignRole('admin'));

        Livewire::test(ListCategoryMaps::class)
            ->callAction(TestAction::make('accept')->table($map));

        $leaf = Category::where('slug', 'yuzuk')->firstOrFail();
        $this->assertSame('Takı > Kadın > Yüzük', $leaf->breadcrumb());
        $map->refresh();
        $this->assertSame($leaf->id, $map->category_id);
        $this->assertNotNull($map->confirmed_at);
        $this->assertSame($leaf->id, $empty->fresh()->category_id);
        $this->assertSame($manual->id, $kept->fresh()->category_id, 'elle atanmış kategori ezilmez');

        // Yeniden eşleme: eski eşleşmenin kategorisindeki ürünler taşınır
        $other = Category::findOrCreatePath('Takı > Yüzük');
        Livewire::test(ListCategoryMaps::class)
            ->filterTable('mapped', null)
            ->callAction(TestAction::make('map')->table($map), ['category_id' => $other->id]);
        $this->assertSame($other->id, $empty->fresh()->category_id);
        $this->assertSame($manual->id, $kept->fresh()->category_id);
    }

    public function test_bulk_accept_and_existing_path_reuse(): void
    {
        $existing = Category::findOrCreatePath('Elektronik > Ses');
        $a = CategoryMap::create(['supplier_id' => $this->supplier->id, 'source_path' => 'A', 'suggested_category_id' => $existing->id, 'suggested_at' => now()]);
        $b = CategoryMap::create(['supplier_id' => $this->supplier->id, 'source_path' => 'B', 'suggested_path' => 'elektronik > ses > Hoparlör', 'suggested_at' => now()]);
        $c = CategoryMap::create(['supplier_id' => $this->supplier->id, 'source_path' => 'C', 'suggested_at' => now()]);

        $this->seed(RoleSeeder::class);
        $this->actingAs(tap(User::factory()->create())->assignRole('operasyon'));

        Livewire::test(ListCategoryMaps::class)
            ->selectTableRecords([$a->id, $b->id, $c->id])
            ->callAction(TestAction::make('accept_suggestions')->table()->bulk());

        $this->assertSame($existing->id, $a->fresh()->category_id);
        $this->assertSame($existing->id, $b->fresh()->category->parent_id, 'mevcut dal slug ile yeniden kullanılır');
        $this->assertNull($c->fresh()->category_id, 'önerisi olmayan dokunulmaz');
        $this->assertSame(1, Category::where('slug', 'elektronik')->count());
    }

    public function test_normalize_drops_invalid_model_output(): void
    {
        $items = [['id' => 1, 'path' => 'x', 'samples' => []], ['id' => 2, 'path' => 'y', 'samples' => []], ['id' => 3, 'path' => 'z', 'samples' => []]];
        $out = ClaudeCategorySuggester::normalize([
            ['map_id' => 1, 'category_id' => 99, 'new_path' => '', 'confidence' => 0.9, 'reason' => 'yok'], // bilinmeyen kategori, yol yok → at
            ['map_id' => 2, 'category_id' => 0, 'new_path' => ' A >  B   C > D > E ', 'confidence' => 1.7, 'reason' => 'r'],
            ['map_id' => 2, 'category_id' => 5, 'new_path' => '', 'confidence' => 0.5, 'reason' => 'tekrar'], // aynı map ikinci kez
            ['map_id' => 3, 'category_id' => 5, 'new_path' => 'yoksay', 'confidence' => -1, 'reason' => 'r'],
            ['map_id' => 42, 'category_id' => 5, 'new_path' => '', 'confidence' => 0.5, 'reason' => 'yabancı'],
        ], $items, [5 => 'Elektronik']);

        $this->assertCount(2, $out);
        $this->assertSame('A > B C > D', $out[0]->newPath);
        $this->assertSame(1.0, $out[0]->confidence);
        $this->assertSame(5, $out[1]->categoryId);
        $this->assertNull($out[1]->newPath);
        $this->assertSame(0.0, $out[1]->confidence);
    }

    public function test_suggest_action_disabled_without_api_key(): void
    {
        config(['services.anthropic.key' => null]);
        $this->seed(RoleSeeder::class);
        $this->actingAs(tap(User::factory()->create())->assignRole('admin'));

        Livewire::test(ListCategoryMaps::class)->assertActionDisabled('suggest');

        config(['services.anthropic.key' => 'test']);
        $this->fakeSuggester(fn () => []);
        CategoryMap::create(['supplier_id' => $this->supplier->id, 'source_path' => 'X']);
        Livewire::test(ListCategoryMaps::class)->callAction('suggest');
        $this->assertCount(1, self::$calls);
    }

    public function test_adopt_copies_supplier_tree_and_skips_mapped(): void
    {
        $existing = Category::findOrCreatePath('Elektronik');
        $a = CategoryMap::create(['supplier_id' => $this->supplier->id, 'source_path' => 'Elektronik > Kulaklık']);
        $b = CategoryMap::create(['supplier_id' => $this->supplier->id, 'source_path' => 'Elektronik > Kulaklık > Bluetooth']);
        $mapped = CategoryMap::create(['supplier_id' => $this->supplier->id, 'source_path' => 'Diğer', 'category_id' => $existing->id]);
        $p = $this->productIn($b, 'Kulaklık X');

        $this->seed(RoleSeeder::class);
        $this->actingAs(tap(User::factory()->create())->assignRole('admin'));

        Livewire::test(ListCategoryMaps::class)
            ->callAction('adopt', ['supplier_id' => $this->supplier->id, 'auto' => true])
            ->assertHasNoActionErrors();

        $leaf = Category::where('slug', 'bluetooth')->firstOrFail();
        $this->assertSame('Elektronik > Kulaklık > Bluetooth', $leaf->breadcrumb());
        $this->assertSame($existing->id, $leaf->parent->parent_id, 'mevcut kök yeniden kullanılır');
        $this->assertSame($leaf->parent_id, $a->fresh()->category_id);
        $this->assertSame($leaf->id, $b->fresh()->category_id);
        $this->assertNotNull($b->fresh()->confirmed_at);
        $this->assertSame($existing->id, $mapped->fresh()->category_id);
        $this->assertSame($leaf->id, $p->fresh()->category_id);
        $this->assertTrue($this->supplier->fresh()->adopt_categories);
        $this->assertSame(1, Category::where('slug', 'elektronik')->count());
    }
}
