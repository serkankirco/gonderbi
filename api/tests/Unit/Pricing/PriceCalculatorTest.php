<?php

namespace Tests\Unit\Pricing;

use App\Domain\Catalog\Models\Category;
use App\Domain\Pricing\Models\PriceRule;
use App\Domain\Pricing\Services\PriceCalculator;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PriceCalculatorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['pricing.pos_rate' => '0.03', 'pricing.shipping_cost' => '75.00']);
    }

    public function test_rounding(): void
    {
        $c = new PriceCalculator;
        $this->assertSame('123.90', (string) $c->round(BigDecimal::of('123.40'), 'x.90'));
        $this->assertSame('124.90', (string) $c->round(BigDecimal::of('123.95'), 'x.90'));
        $this->assertSame('123.90', (string) $c->round(BigDecimal::of('123.90'), 'x.90'));
        $this->assertSame('123.99', (string) $c->round(BigDecimal::of('123.01'), 'x.99'));
        $this->assertSame('123.41', (string) $c->round(BigDecimal::of('123.401'), 'none'));
    }

    public function test_margin_applied_when_contribution_is_enough(): void
    {
        PriceRule::create(['scope' => 'global', 'margin_percent' => 20, 'min_margin_amount' => 60, 'rounding' => 'x.90']);

        // 1000 × 1.20 = 1200 → 1200.90 ; eşik (1500) altı, kargo müşteriden: net = 1200.90 − 1000 − 36.03 = 164.87 ≥ 60
        $this->assertSame('1200.90', (new PriceCalculator)->salePrice('1000.00', 1, null));
    }

    public function test_min_margin_floor_for_cheap_items(): void
    {
        PriceRule::create(['scope' => 'global', 'margin_percent' => 20, 'min_margin_amount' => 60, 'rounding' => 'x.90']);
        $calc = new PriceCalculator;

        // 100 × 1.2 = 120 → net 16.40 < 60; eşik altı, kargo müşteriden: taban = (100 + 60) / 0.97 = 164.95 → 165.90
        $price = $calc->salePrice('100.00', 1, null);
        $this->assertSame('165.90', $price);
        $this->assertTrue($calc->netProfit($price, '100')->isGreaterThanOrEqualTo(60));
    }

    public function test_shipping_is_ours_only_above_free_shipping_threshold(): void
    {
        PriceRule::create(['scope' => 'global', 'margin_percent' => 20, 'min_margin_amount' => 60, 'rounding' => 'x.90']);
        $calc = new PriceCalculator;

        $this->assertFalse($calc->bearsShipping(BigDecimal::of('1499.99')));
        $this->assertTrue($calc->bearsShipping(BigDecimal::of('1500.00')));

        // 1300 × 1.2 = 1560.90 ≥ 1500: kargo bizden, net = 1560.90 − 1300 − 46.83 − 75 = 139.07
        $this->assertSame('1560.90', $calc->salePrice('1300.00', 1, null));
        $this->assertSame('139.07', (string) $calc->netProfit('1560.90', '1300')->toScale(2, RoundingMode::HalfUp));
    }

    public function test_floor_never_drops_below_margin_price_across_threshold(): void
    {
        // Düşük marj: 1450 × 1.05 = 1522.50 → 1522.90 (eşik üstü, kargo bizden) → net < 60.
        // Kargosuz taban (1450+60)/0.97 = 1556.70 eşik üstü → kargolu taban (1450+75+60)/0.97 = 1634.03 → 1634.90
        PriceRule::create(['scope' => 'global', 'margin_percent' => 5, 'min_margin_amount' => 60, 'rounding' => 'x.90']);
        $calc = new PriceCalculator;
        $this->assertSame('1634.90', $calc->salePrice('1450.00', 1, null));

        // Eşiğin hemen üstündeki marj fiyatı, kargosuz tabanla eşik altına düşürülmez:
        // 1400 × 1.08 = 1512 → 1512.90, net = 1512.90 − 1400 − 45.39 − 75 < 60; kargosuz taban 1505.16 → 1505.90 (eşik üstü) → kargolu
        PriceRule::query()->update(['margin_percent' => 8]);
        $calc->flush();
        $p = BigDecimal::of($calc->salePrice('1400.00', 1, null));
        $this->assertTrue($p->isGreaterThanOrEqualTo('1512.90'));
        $this->assertTrue($calc->netProfit($p, '1400')->isGreaterThanOrEqualTo(60));
    }

    public function test_prices_are_monotonic_in_cost(): void
    {
        PriceRule::create(['scope' => 'global', 'margin_percent' => 20, 'min_margin_amount' => 60, 'rounding' => 'x.90']);
        $calc = new PriceCalculator;
        $prev = BigDecimal::zero();
        for ($cost = 10; $cost <= 3000; $cost += 10) {
            $p = BigDecimal::of($calc->salePrice((string) $cost, 1, null));
            $this->assertTrue($p->isGreaterThanOrEqualTo($prev), "maliyet {$cost}: {$p} < {$prev}");
            $this->assertTrue($calc->netProfit($p, (string) $cost)->isGreaterThanOrEqualTo(60), "maliyet {$cost}: net < 60");
            $prev = $p;
        }
    }

    public function test_rule_priority_supplier_over_brand_over_category_over_global(): void
    {
        $root = Category::create(['name' => 'Elektronik']);
        $leaf = Category::create(['name' => 'Kulaklık', 'parent_id' => $root->id]);

        PriceRule::create(['scope' => 'global', 'margin_percent' => 10, 'rounding' => 'none']);
        PriceRule::create(['scope' => 'category', 'scope_id' => $root->id, 'margin_percent' => 11, 'rounding' => 'none']);
        PriceRule::create(['scope' => 'category', 'scope_id' => $leaf->id, 'margin_percent' => 12, 'rounding' => 'none']);
        PriceRule::create(['scope' => 'brand', 'scope_id' => 7, 'margin_percent' => 13, 'rounding' => 'none']);
        PriceRule::create(['scope' => 'supplier', 'scope_id' => 3, 'margin_percent' => 14, 'rounding' => 'none']);

        $c = new PriceCalculator;
        $path = [$root->id, $leaf->id];
        $this->assertSame('14.00', $c->ruleFor(3, 7, $path)['margin_percent']);
        $this->assertSame('13.00', $c->ruleFor(9, 7, $path)['margin_percent']);
        $this->assertSame('12.00', $c->ruleFor(9, null, $path)['margin_percent'], 'Derin kategori önce');
        $this->assertSame('11.00', $c->ruleFor(9, null, [$root->id])['margin_percent']);
        $this->assertSame('10.00', $c->ruleFor(9, null, [])['margin_percent']);
    }
}
