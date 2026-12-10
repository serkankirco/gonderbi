<?php

namespace Tests\Feature\Admin;

use App\Domain\Catalog\Enums\ContentSource;
use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Supply\Models\Supplier;
use App\Domain\Supply\Models\SupplierOffer;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Filament\Resources\Products\RelationManagers\OffersRelationManager;
use App\Filament\Resources\Products\RelationManagers\VariantsRelationManager;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ProductAdminTest extends TestCase
{
    use RefreshDatabase;

    private Category $leaf;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->actingAs(tap(User::factory()->create())->assignRole('operasyon'));
        $this->leaf = Category::findOrCreatePath('Elektronik > Telefon Aksesuarları > Kılıf');
    }

    private function product(string $title, array $attrs = [], bool $sellable = true): Product
    {
        $p = Product::create(['title' => $title] + $attrs);
        $v = $p->variants()->create(['sku' => 'GB'.$p->id, 'price' => 199.9, 'stock_cached' => $sellable ? 5 : 0, 'is_active' => $sellable]);
        SupplierOffer::create([
            'supplier_id' => Supplier::firstOrCreate(['name' => 'Hepsibayi'])->id, 'variant_id' => $v->id,
            'supplier_sku' => 'HB-'.$p->id, 'cost_price' => 120, 'stock' => 5, 'last_seen_at' => now(),
        ]);

        return $p;
    }

    public function test_list_search_and_filters(): void
    {
        $kilif = $this->product('iPhone 15 Kılıf', ['category_id' => $this->leaf->id, 'model_code' => 'AS7']);
        $kablo = $this->product('Type-C Kablo', [], false);

        Livewire::test(ListProducts::class)
            ->assertCanSeeTableRecords([$kilif, $kablo])
            ->searchTable('as7')->assertCanSeeTableRecords([$kilif])->assertCanNotSeeTableRecords([$kablo])
            ->searchTable('HB-'.$kablo->id)->assertCanSeeTableRecords([$kablo])->assertCanNotSeeTableRecords([$kilif])
            ->searchTable(null)
            ->filterTable('category', Category::where('slug', 'elektronik')->value('id'))
            ->assertCanSeeTableRecords([$kilif])->assertCanNotSeeTableRecords([$kablo])
            ->removeTableFilters()
            ->filterTable('in_stock', true)->assertCanNotSeeTableRecords([$kablo]);
    }

    public function test_bulk_publish_respects_rules(): void
    {
        $ready = $this->product('Hazır', ['category_id' => $this->leaf->id, 'content_source' => ContentSource::Ai]);
        $supplierText = $this->product('Tedarikçi metni', ['category_id' => $this->leaf->id]);
        $noCategory = $this->product('Kategorisiz', ['content_source' => ContentSource::Manual]);

        Livewire::test(ListProducts::class)
            ->selectTableRecords([$ready->id, $supplierText->id, $noCategory->id])
            ->callAction(TestAction::make('publish')->table()->bulk())
            ->assertNotified();

        $this->assertSame(ProductStatus::Active, $ready->fresh()->status);
        $this->assertSame(ProductStatus::Draft, $supplierText->fresh()->status, 'tedarikçi metni yayınlanmaz');
        $this->assertSame(ProductStatus::Draft, $noCategory->fresh()->status);
    }

    public function test_edit_marks_content_manual_and_blocks_invalid_publish(): void
    {
        $p = $this->product('Eski başlık', ['category_id' => $this->leaf->id]);

        Livewire::test(EditProduct::class, ['record' => $p->getRouteKey()])
            ->fillForm(['status' => ProductStatus::Active->value])
            ->call('save')
            ->assertHasErrors(['data.status']);
        $this->assertSame(ProductStatus::Draft, $p->fresh()->status);

        Livewire::test(EditProduct::class, ['record' => $p->getRouteKey()])
            ->fillForm(['title' => 'Yeni başlık', 'status' => ProductStatus::Active->value])
            ->call('save')
            ->assertHasNoFormErrors();

        $p->refresh();
        $this->assertSame('Yeni başlık', $p->title);
        $this->assertSame(ContentSource::Manual, $p->content_source);
        $this->assertSame(ProductStatus::Active, $p->status, 'elle yazılınca yayınlanabilir');
    }

    public function test_relation_managers_render(): void
    {
        $p = $this->product('X');

        Livewire::test(VariantsRelationManager::class, ['ownerRecord' => $p, 'pageClass' => EditProduct::class])
            ->assertCanSeeTableRecords($p->variants);
        Livewire::test(OffersRelationManager::class, ['ownerRecord' => $p, 'pageClass' => EditProduct::class])
            ->assertCanSeeTableRecords($p->offers)
            ->assertSee('HB-'.$p->id);
        $this->get(route('filament.admin.resources.products.edit', $p))->assertOk();
    }

    public function test_roles(): void
    {
        $this->actingAs(tap(User::factory()->create())->assignRole('icerik'))
            ->get('/admin/products')->assertOk();
        $this->actingAs(User::factory()->create())->get('/admin/products')->assertForbidden();
    }
}
