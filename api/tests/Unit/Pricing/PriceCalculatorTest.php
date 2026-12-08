<?php

namespace Tests\Unit\Pricing;

use App\Domain\Catalog\Models\Category;
use App\Domain\Pricing\Models\PriceRule;
use App\Domain\Pricing\Services\PriceCalculator;
use Brick\Math\BigDecimal;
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

        // 1000 × 1.20 = 1200 → 1200.90 ; katkı = 1200.90 − 1000 − 36.03 − 75 = 89.87 ≥ 60
        $this->assertSame('1200.90', (new PriceCalculator)->salePrice('1000.00', 1, null));
    }

    public function test_min_margin_floor_for_cheap_items(): void
    {
        PriceRule::create(['scope' => 'global', 'margin_percent' => 20, 'min_margin_amount' => 60, 'rounding' => 'x.90']);

        // 100 × 1.2 = 120 → katkı negatif; taban = (100 + 75 + 60) / 0.97 = 242.27 → 242.90
        $price = (new PriceCalculator)->salePrice('100.00', 1, null);
        $this->assertSame('242.90', $price);

        $contribution = BigDecimal::of($price)->minus('100')->minus(BigDecimal::of($price)->multipliedBy('0.03'))->minus('75');
        $this->assertTrue($contribution->isGreaterThanOrEqualTo(60));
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
