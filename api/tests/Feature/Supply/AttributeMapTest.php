<?php

namespace Tests\Feature\Supply;

use App\Domain\Catalog\Models\Product;
use App\Domain\Supply\Models\AttributeMap;
use App\Domain\Supply\Models\Supplier;
use App\Domain\Supply\Models\SupplierOffer;
use App\Filament\Resources\AttributeMaps\Pages\ListAttributeMaps;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AttributeMapTest extends TestCase
{
    use RefreshDatabase;

    public function test_bulk_map_rewrites_variant_options(): void
    {
        config(['import.queue_connection' => 'sync']);
        $supplier = Supplier::create(['name' => 'T']);
        $p = Product::create(['title' => 'Kılıf']);

        $offers = collect(['Şeffaf 2', 'ŞEFFAF'])->map(function ($renk, $i) use ($supplier, $p) {
            $v = $p->variants()->create(['sku' => "GB{$i}", 'options' => ['renk' => $renk]]);

            return SupplierOffer::create([
                'supplier_id' => $supplier->id, 'variant_id' => $v->id, 'supplier_sku' => "S{$i}",
                'cost_price' => 10, 'stock' => 5, 'source_options' => ['renk' => $renk],
            ]);
        });
        $this->artisan('catalog:normalize-options')->assertSuccessful();

        $this->assertSame(2, AttributeMap::count());
        $this->assertSame(['renk' => 'Şeffaf'], $offers[1]->variant->fresh()->options, 'otomatik temizlik');
        $this->assertSame(['renk' => 'Şeffaf 2'], $offers[0]->variant->fresh()->options);

        $this->seed(RoleSeeder::class);
        $this->actingAs(tap(User::factory()->create())->assignRole('operasyon'));
        $maps = AttributeMap::all();

        Livewire::test(ListAttributeMaps::class)
            ->assertCanSeeTableRecords($maps)
            ->selectTableRecords($maps->modelKeys())
            ->callAction(TestAction::make('set_value')->table()->bulk(), ['target_value' => 'Şeffaf']);

        $this->assertSame(['renk' => 'Şeffaf'], $offers[0]->variant->fresh()->options);

        Livewire::test(ListAttributeMaps::class)
            ->selectTableRecords($maps->modelKeys())
            ->callAction(TestAction::make('reset')->table()->bulk());
        $this->assertSame(['renk' => 'Şeffaf 2'], $offers[0]->variant->fresh()->options, 'otomatiğe dönünce ham yazım');
    }

    public function test_icerik_role_cannot_access(): void
    {
        $this->seed(RoleSeeder::class);
        $this->actingAs(tap(User::factory()->create())->assignRole('icerik'));
        $this->get('/admin/attribute-maps')->assertForbidden();
    }
}
