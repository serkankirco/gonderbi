<?php

namespace App\Domain\Pricing\Services;

use App\Domain\Pricing\Models\PriceRule;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Collection;

/**
 * CLAUDE.md §6:
 *   satış = yuvarla(maliyet_kdv_dahil × (1 + marj%))
 *   net = satış − maliyet − pos − (satış ≥ ücretsiz kargo eşiği ? kargo : 0)
 *   net < min_marj  →  satış = (maliyet [+ kargo] + min_marj) / (1 − pos_oranı), yuvarla
 *   Eşik altında kargoyu müşteri öder (sepette ayrı ücret), fiyata eklenmez.
 *
 * Kural önceliği: tedarikçi > marka > kategori (derin olan önce) > global; aynı kapsamda priority büyük olan.
 * Float yok: brick/math BigDecimal.
 */
class PriceCalculator
{
    private const SCOPE_RANK = ['supplier' => 4, 'brand' => 3, 'category' => 2, 'global' => 1];

    /** @var Collection<int, PriceRule>|null */
    private ?Collection $rules = null;

    /**
     * @param  list<int>  $categoryAncestry  kök → yaprak sıralı kategori id'leri
     */
    public function salePrice(string $cost, int $supplierId, ?int $brandId, array $categoryAncestry = []): string
    {
        return $this->priceWithRule($cost, $this->ruleFor($supplierId, $brandId, $categoryAncestry));
    }

    /**
     * Verilen kural değerleriyle satış fiyatı (admin önizlemesi de bunu kullanır).
     *
     * @param  array{margin_percent:string|int|float,min_margin_amount:string|int|float,rounding:string}  $rule
     */
    public function priceWithRule(string $cost, array $rule): string
    {
        $margin = BigDecimal::of((string) $rule['margin_percent'])->dividedBy(100, 6);
        $minMargin = BigDecimal::of((string) $rule['min_margin_amount']);
        $posRate = BigDecimal::of(config('pricing.pos_rate'));
        $shipping = BigDecimal::of(config('pricing.shipping_cost'));
        $cost = BigDecimal::of($cost);

        $one = BigDecimal::one();
        $marginPrice = $this->round($cost->multipliedBy($margin->plus(1)), $rule['rounding']);
        $price = $marginPrice;

        if ($this->netProfit($price, $cost)->isLessThan($minMargin)) {
            // Önce kargosuz taban (müşteri öder). Eşiği aşıyorsa ya da marj fiyatının altına
            // iniyorsa kargo bize düşer → kargolu taban.
            $price = $this->round($cost->plus($minMargin)->dividedBy($one->minus($posRate), 4, RoundingMode::Up), $rule['rounding']);
            if ($this->bearsShipping($price) || $price->isLessThan($marginPrice)) {
                $price = $this->round($cost->plus($shipping)->plus($minMargin)
                    ->dividedBy($one->minus($posRate), 4, RoundingMode::Up), $rule['rounding']);
            }
        }

        return (string) $price->toScale(2);
    }

    /** Ücretsiz kargo eşiği üstünde kargo bizden */
    public function bearsShipping(BigDecimal $price): bool
    {
        return $price->isGreaterThanOrEqualTo(BigDecimal::of((string) config('pricing.free_shipping_threshold')));
    }

    /** Satıştan kalan: fiyat − maliyet − POS − (eşik üstündeyse) kargo */
    public function netProfit(BigDecimal|string $price, BigDecimal|string $cost): BigDecimal
    {
        $price = BigDecimal::of((string) $price);
        $net = $price->minus((string) $cost)->minus($price->multipliedBy((string) config('pricing.pos_rate')));

        return $this->bearsShipping($price) ? $net->minus((string) config('pricing.shipping_cost')) : $net;
    }

    /**
     * @return array{margin_percent:string,min_margin_amount:string,rounding:string,rule_id:?int}
     */
    public function ruleFor(int $supplierId, ?int $brandId, array $categoryAncestry): array
    {
        $this->rules ??= PriceRule::where('is_active', true)->get();
        $depth = array_flip($categoryAncestry); // derinlik = index

        $best = $this->rules
            ->filter(fn (PriceRule $r) => match ($r->scope) {
                'supplier' => $r->scope_id === $supplierId,
                'brand' => $brandId !== null && $r->scope_id === $brandId,
                'category' => isset($depth[$r->scope_id]),
                'global' => true,
                default => false,
            })
            ->sortByDesc(fn (PriceRule $r) => [
                self::SCOPE_RANK[$r->scope] ?? 0,
                $r->scope === 'category' ? $depth[$r->scope_id] : 0,
                $r->priority,
            ])
            ->first();

        if (! $best) {
            return [
                'margin_percent' => (string) config('pricing.default_margin_percent'),
                'min_margin_amount' => (string) config('pricing.default_min_margin_amount'),
                'rounding' => (string) config('pricing.default_rounding'),
                'rule_id' => null,
            ];
        }

        return [
            'margin_percent' => (string) $best->margin_percent,
            'min_margin_amount' => (string) $best->min_margin_amount,
            'rounding' => $best->rounding,
            'rule_id' => $best->id,
        ];
    }

    /** x.90 / x.99: aşağı yuvarlanmaz, fiyatın üstündeki ilk .90/.99 */
    public function round(BigDecimal $price, string $mode): BigDecimal
    {
        $price = $price->toScale(2, RoundingMode::Up);

        $ending = match ($mode) {
            'x.90' => BigDecimal::of('0.90'),
            'x.99' => BigDecimal::of('0.99'),
            default => null,
        };
        if ($ending === null) {
            return $price;
        }

        $candidate = $price->toScale(0, RoundingMode::Down)->plus($ending);
        if ($candidate->isLessThan($price)) {
            $candidate = $candidate->plus(1);
        }

        return $candidate->toScale(2);
    }

    public function flush(): void
    {
        $this->rules = null;
    }
}
