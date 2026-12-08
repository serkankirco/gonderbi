<?php

namespace Tests\Feature\Admin;

use App\Domain\Catalog\Models\Brand;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Services\VariantRecalculator;
use App\Domain\Pricing\Jobs\RecalculatePrices;
use App\Domain\Pricing\Models\PriceRule;
use App\Domain\Supply\Models\Supplier;
use App\Filament\Resources\PriceRules\Pages\CreatePriceRule;
use App\Filament\Resources\PriceRules\Pages\EditPriceRule;
use App\Filament\Resources\PriceRules\Pages\ListPriceRules;
use App\Filament\Resources\PriceRules\Schemas\PriceRuleForm;
use App\Models\User;
use Database\Seeders\PriceRuleSeeder;
use Database\Seeders\RoleSeeder;
use Filament\Actions\DeleteAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

class PriceRuleAdminTest extends TestCase
{
    use RefreshDatabase;

    private PriceRule $global;

    protected function setUp(): void
    {
        parent::setUp();
        config(['pricing.pos_rate' => '0.03', 'pricing.shipping_cost' => '75.00', 'pricing.free_shipping_threshold' => '1500.00']);
        $this->seed([RoleSeeder::class, PriceRuleSeeder::class]);
        $this->global = PriceRule::where('scope', 'global')->sole();
        $this->actingAs(tap(User::factory()->create())->assignRole('admin'));
    }

    /** Elektronik > Projeksiyon altında 6336.20 TL maliyetli tek teklifli ürün */
    private function offer(): array
    {
        $root = Category::create(['name' => 'Elektronik']);
        $leaf = Category::create(['name' => 'Projeksiyon', 'parent_id' => $root->id]);
        $supplier = Supplier::create(['name' => 'Hepsibayi', 'sla_hours' => 48]);
        $product = Product::create(['title' => 'Projektör', 'category_id' => $leaf->id, 'brand_id' => Brand::create(['name' => 'X', 'slug' => 'x'])->id]);
        $variant = $product->variants()->create(['sku' => 'GB1', 'options' => (object) [], 'is_active' => false]);
        $supplier->offers()->create(['variant_id' => $variant->id, 'supplier_sku' => 'S1', 'cost_price' => '6336.20',
            'currency' => 'TRY', 'vat_rate' => 20, 'stock' => 10, 'last_seen_at' => now(), 'is_active' => true]);

        (new RecalculatePrices)->handle(app(VariantRecalculator::class));

        return [$root, $leaf, $variant->fresh()];
    }

    public function test_list_renders_and_content_role_is_forbidden(): void
    {
        Livewire::test(ListPriceRules::class)->assertCanSeeTableRecords([$this->global])->assertSee('Tüm ürünler');

        $this->actingAs(tap(User::factory()->create())->assignRole('icerik'));
        $this->get('/admin/price-rules')->assertForbidden();
    }

    public function test_category_rule_reprices_variants_in_subtree(): void
    {
        [$root, , $variant] = $this->offer();
        $this->assertSame('7603.90', (string) $variant->price); // genel %20

        Livewire::test(CreatePriceRule::class)
            ->fillForm(['scope' => 'category', 'scope_id' => $root->id, 'margin_percent' => 10, 'min_margin_amount' => 60, 'rounding' => 'x.90'])
            ->call('create')
            ->assertHasNoFormErrors();

        // 6336.20 × 1.10 = 6969.82 → 6969.90 (kural üst kategoride, alt kategoriye de uygulanır)
        $this->assertSame('6969.90', (string) $variant->fresh()->price);

        // Kural silinince genel kurala döner
        $rule = PriceRule::where('scope', 'category')->sole();
        Livewire::test(EditPriceRule::class, ['record' => $rule->id])->callAction(DeleteAction::class);
        $this->assertSame('7603.90', (string) $variant->fresh()->price);
    }

    public function test_rule_save_queues_single_recalculation(): void
    {
        Queue::fake();
        Livewire::test(EditPriceRule::class, ['record' => $this->global->id])
            ->fillForm(['margin_percent' => 15])
            ->call('save')
            ->assertHasNoFormErrors();

        Queue::assertPushed(RecalculatePrices::class, 1);
    }

    public function test_duplicate_target_and_missing_target_are_rejected(): void
    {
        $cat = Category::create(['name' => 'Giyim']);
        PriceRule::create(['scope' => 'category', 'scope_id' => $cat->id, 'margin_percent' => 30, 'min_margin_amount' => 60]);

        Livewire::test(CreatePriceRule::class)
            ->fillForm(['scope' => 'category', 'scope_id' => $cat->id, 'margin_percent' => 35, 'min_margin_amount' => 60, 'rounding' => 'x.90'])
            ->call('create')
            ->assertHasFormErrors(['scope']);

        Livewire::test(CreatePriceRule::class)
            ->fillForm(['scope' => 'global', 'margin_percent' => 35, 'min_margin_amount' => 60, 'rounding' => 'x.90'])
            ->call('create')
            ->assertHasFormErrors(['scope']);

        Livewire::test(CreatePriceRule::class)
            ->fillForm(['scope' => 'brand', 'scope_id' => null, 'margin_percent' => 35, 'min_margin_amount' => 60, 'rounding' => 'x.90'])
            ->call('create')
            ->assertHasFormErrors(['scope_id' => 'required']);
    }

    public function test_switching_rule_to_global_clears_target(): void
    {
        $rule = PriceRule::create(['scope' => 'brand', 'scope_id' => Brand::create(['name' => 'Y', 'slug' => 'y'])->id, 'margin_percent' => 30, 'min_margin_amount' => 60]);
        $this->global->delete(); // model seviyesinde mümkün; panelde değil

        $rule->update(['scope' => 'global']);
        $this->assertNull($rule->fresh()->scope_id);
    }

    public function test_global_rule_cannot_be_deleted(): void
    {
        Livewire::test(EditPriceRule::class, ['record' => $this->global->id])->assertActionHidden(DeleteAction::class);
    }

    public function test_preview_shows_floor_for_cheap_items(): void
    {
        $html = (string) PriceRuleForm::preview(20, 60, 'x.90');

        // 100 TL: %20 → 120 TL ama net kâr tabanı (60) devreye girer: (100+60)/0.97 = 164.95 → 165.90 (kargo müşteriden)
        $this->assertStringContainsString('165,90 TL', $html);
        $this->assertStringContainsString('min. kâr tabanı devrede', $html);
        $this->assertStringContainsString('kargo müşteriden', $html);
        $this->assertStringContainsString('ücretsiz kargo (bizden)', $html);
        // 10.000 TL: 12.000,90? hayır → 12.000 tam → x.90 = 12.000,90
        $this->assertStringContainsString('12.000,90 TL', $html);
    }
}
