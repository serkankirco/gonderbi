<?php

namespace Tests\Feature\Supply;

use App\Domain\Supply\Models\Supplier;
use App\Domain\Supply\Models\SupplierOffer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SellableOfferTest extends TestCase
{
    use RefreshDatabase;

    private function offer(Supplier $s, array $attrs = []): SupplierOffer
    {
        static $i = 0;

        return SupplierOffer::create(array_merge([
            'supplier_id' => $s->id,
            'supplier_sku' => 'SKU-'.++$i,
            'cost_price' => '100.00',
            'stock' => 10,
            'last_seen_at' => now(),
        ], $attrs));
    }

    public function test_safety_rules_filter_unsellable_offers(): void
    {
        $s = Supplier::create(['name' => 'T1', 'min_stock_threshold' => 2]);

        $ok = $this->offer($s);
        $this->offer($s, ['stock' => 1]);                                   // hayalet stok
        $this->offer($s, ['last_seen_at' => now()->subMinutes(121)]);       // bayat
        $this->offer($s, ['is_active' => false]);                           // deaktif
        $this->offer($s, ['review_reason' => 'price_jump']);                // incelemede

        $this->assertEquals([$ok->id], SupplierOffer::sellable()->pluck('id')->all());
    }

    public function test_threshold_is_per_supplier(): void
    {
        $strict = Supplier::create(['name' => 'Strict', 'min_stock_threshold' => 5]);
        $loose = Supplier::create(['name' => 'Loose', 'min_stock_threshold' => 1]);

        $this->offer($strict, ['stock' => 3]);
        $looseOffer = $this->offer($loose, ['stock' => 1]);

        $this->assertEquals([$looseOffer->id], SupplierOffer::sellable()->pluck('id')->all());
    }

    public function test_inactive_supplier_offers_are_not_sellable(): void
    {
        $s = Supplier::create(['name' => 'Off', 'is_active' => false]);
        $this->offer($s);

        $this->assertSame(0, SupplierOffer::sellable()->count());
    }
}
