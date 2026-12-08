<?php

namespace Tests\Feature\Admin;

use App\Domain\Catalog\Models\Category;
use App\Domain\Import\Enums\ImportStatus;
use App\Domain\Import\Enums\ImportType;
use App\Domain\Import\Models\ImportRun;
use App\Domain\Supply\Models\CategoryMap;
use App\Domain\Supply\Models\Supplier;
use App\Filament\Resources\CategoryMaps\Pages\ListCategoryMaps;
use App\Filament\Resources\ImportRuns\Pages\ListImportRuns;
use App\Filament\Resources\ImportRuns\Pages\ViewImportRun;
use App\Filament\Resources\ImportRuns\RelationManagers\ErrorsRelationManager;
use App\Filament\Resources\Suppliers\Pages\EditSupplier;
use App\Filament\Resources\Suppliers\RelationManagers\FeedsRelationManager;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SupplyAdminTest extends TestCase
{
    use RefreshDatabase;

    private Supplier $supplier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->actingAs(tap(User::factory()->create())->assignRole('admin'));
        $this->supplier = Supplier::create(['name' => 'Hepsibayi', 'sla_hours' => 48]);
    }

    public function test_pages_render(): void
    {
        $feed = $this->supplier->feeds()->create(['url' => 'https://ornek.test/xml/GIZLI-TOKEN', 'mapping' => config('feed_presets.netafast.mapping')]);
        $run = ImportRun::create(['supplier_feed_id' => $feed->id, 'type' => ImportType::Full, 'status' => ImportStatus::Completed,
            'stats' => ['items' => 10, 'created' => 12, 'errors' => 1]]);
        $run->errors()->create(['supplier_sku' => 'X1', 'code' => 'invalid_price', 'message' => 'Fiyat yok', 'payload' => ['xml' => '<product/>']]);

        foreach (['/admin/suppliers', "/admin/suppliers/{$this->supplier->id}/edit", '/admin/import-runs', "/admin/import-runs/{$run->id}", '/admin/category-maps'] as $url) {
            $this->get($url)->assertOk();
        }

        // Feed token'ı listede görünmez
        Livewire::test(FeedsRelationManager::class, ['ownerRecord' => $this->supplier, 'pageClass' => EditSupplier::class])
            ->assertCanSeeTableRecords([$feed])
            ->assertSee('ornek.test/…')
            ->assertDontSee('GIZLI-TOKEN');

        Livewire::test(ListImportRuns::class)->assertCanSeeTableRecords([$run]);
        Livewire::test(ViewImportRun::class, ['record' => $run->id])->assertSee('Yeni teklif');
        Livewire::test(ErrorsRelationManager::class, ['ownerRecord' => $run, 'pageClass' => ViewImportRun::class])
            ->assertSee('Fiyat yok / geçersiz');
    }

    public function test_content_role_cannot_see_suppliers(): void
    {
        $this->actingAs(tap(User::factory()->create())->assignRole('icerik'));
        $this->get('/admin/suppliers')->assertForbidden();
        $this->get('/admin/import-runs')->assertForbidden();
    }

    public function test_create_feed_with_preset_and_run_now(): void
    {
        config(['import.allow_file_urls' => true]);

        Livewire::test(FeedsRelationManager::class, ['ownerRecord' => $this->supplier, 'pageClass' => EditSupplier::class])
            ->callAction(TestAction::make('create')->table(), [
                'url' => 'file://'.base_path('tests/Fixtures/feeds/netafast.xml'),
                'preset' => 'netafast',
                'format' => 'xml',
                'full_sync_cron' => '0 3 * * *',
                'stock_sync_cron' => '*/30 * * * *',
                'is_active' => true,
            ])
            ->assertHasNoFormErrors();

        $feed = $this->supplier->feeds()->sole();
        $this->assertSame('/products/product', $feed->mapping['item_path']);

        Livewire::test(FeedsRelationManager::class, ['ownerRecord' => $this->supplier, 'pageClass' => EditSupplier::class])
            ->callAction(TestAction::make('run_full')->table($feed));

        // Test ortamında kuyruk sync: run tamamlanmış olmalı
        $this->assertSame(ImportStatus::Completed, ImportRun::where('supplier_feed_id', $feed->id)->sole()->status);
    }

    public function test_feed_rejects_bad_cron_bad_json_and_file_url_in_production(): void
    {
        config(['import.allow_file_urls' => false]);

        Livewire::test(FeedsRelationManager::class, ['ownerRecord' => $this->supplier, 'pageClass' => EditSupplier::class])
            ->callAction(TestAction::make('create')->table(), [
                'url' => 'file:///etc/passwd',
                'format' => 'xml',
                'full_sync_cron' => 'her gece',
                'mapping' => '{bozuk',
            ])
            ->assertHasFormErrors(['url', 'full_sync_cron', 'mapping']);

        $this->assertSame(0, $this->supplier->feeds()->count());
    }

    public function test_map_pending_categories_in_bulk(): void
    {
        $cat = Category::create(['name' => 'Projeksiyon']);
        $maps = collect(['Projeksiyon', 'Elektronik > Projektör'])
            ->map(fn ($p) => CategoryMap::create(['supplier_id' => $this->supplier->id, 'source_path' => $p]));
        $done = CategoryMap::create(['supplier_id' => $this->supplier->id, 'source_path' => 'Eski', 'category_id' => $cat->id]);

        Livewire::test(ListCategoryMaps::class)
            ->assertCanSeeTableRecords($maps)
            ->assertCanNotSeeTableRecords([$done]) // varsayılan filtre: bekleyenler
            ->selectTableRecords($maps->pluck('id')->all())
            ->callAction(TestAction::make('assign')->table()->bulk(), ['category_id' => $cat->id]);

        foreach ($maps as $m) {
            $m->refresh();
            $this->assertSame($cat->id, $m->category_id);
            $this->assertNotNull($m->confirmed_at);
            $this->assertSame(auth()->id(), $m->confirmed_by);
        }
    }
}
