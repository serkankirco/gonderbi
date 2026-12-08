<?php

namespace App\Filament\Resources\PriceRules\Schemas;

use App\Domain\Catalog\Models\Brand;
use App\Domain\Catalog\Models\Category;
use App\Domain\Pricing\Models\PriceRule;
use App\Domain\Pricing\Services\PriceCalculator;
use App\Domain\Supply\Models\Supplier;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;

class PriceRuleForm
{
    /** Önizlemede gösterilen örnek maliyetler (KDV dahil alış) */
    public const SAMPLE_COSTS = ['100', '500', '1200', '2000', '10000'];

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Kapsam')
                    ->description('Öncelik: tedarikçi > marka > kategori (alt kategori üstünü ezer) > genel.')
                    ->columns(2)
                    ->schema([
                        Select::make('scope')
                            ->label('Kapsam')
                            ->options(PriceRule::SCOPES)
                            ->default('category')
                            ->required()
                            ->live()
                            ->afterStateUpdated(fn (Set $set) => $set('scope_id', null))
                            ->rule(fn (Get $get, ?PriceRule $record) => function (string $attr, $value, $fail) use ($get, $record) {
                                $value = $get('scope_id');
                                $dupe = PriceRule::where('scope', $get('scope'))
                                    ->when($get('scope') === 'global',
                                        fn ($q) => $q->whereNull('scope_id'),
                                        fn ($q) => $q->where('scope_id', $value))
                                    ->when($record, fn ($q) => $q->whereKeyNot($record->id))
                                    ->exists();
                                if ($dupe) {
                                    $fail('Bu hedef için zaten bir kural var; onu düzenle.');
                                }
                            }),
                        Select::make('scope_id')
                            ->label(fn (Get $get) => PriceRule::SCOPES[$get('scope')] ?? 'Hedef')
                            ->options(fn (Get $get) => match ($get('scope')) {
                                'category' => Category::breadcrumbOptions(),
                                'brand' => Brand::orderBy('name')->pluck('name', 'id')->all(),
                                'supplier' => Supplier::orderBy('name')->pluck('name', 'id')->all(),
                                default => [],
                            })
                            ->searchable()
                            ->visible(fn (Get $get) => $get('scope') !== 'global')
                            ->required(fn (Get $get) => $get('scope') !== 'global'),
                    ]),
                Section::make('Kâr')
                    ->columns(3)
                    ->schema([
                        TextInput::make('margin_percent')
                            ->label('Kâr marjı')
                            ->suffix('%')
                            ->numeric()->minValue(0)->maxValue(300)->step('0.01')
                            ->default(20)->required()
                            ->live(onBlur: true),
                        TextInput::make('min_margin_amount')
                            ->label('Min. net kâr')
                            ->helperText('POS komisyonu ve kargo düşüldükten sonra.')
                            ->suffix('TL')
                            ->numeric()->minValue(0)->step('0.01')
                            ->default(60)->required()
                            ->live(onBlur: true),
                        Select::make('rounding')
                            ->label('Yuvarlama')
                            ->options(PriceRule::ROUNDINGS)
                            ->default('x.90')->required()
                            ->live(),
                        TextInput::make('priority')
                            ->label('Öncelik (aynı kapsamda)')
                            ->numeric()->default(0)
                            ->helperText('Normalde 0 bırak.'),
                        Toggle::make('is_active')->label('Aktif')->default(true)->inline(false)
                            ->disabled(fn (Get $get) => $get('scope') === 'global')
                            ->helperText(fn (Get $get) => $get('scope') === 'global' ? 'Genel kural hep aktif (yedek kural).' : null),
                    ]),
                Section::make('Önizleme')
                    ->description(fn () => sprintf('POS %%%s. %s TL ve üstü ücretsiz kargo (%s TL bizden); altında kargoyu müşteri öder.',
                        rtrim(rtrim(number_format((float) config('pricing.pos_rate') * 100, 2, ',', ''), '0'), ','),
                        number_format((float) config('pricing.free_shipping_threshold'), 0, ',', '.'),
                        number_format((float) config('pricing.shipping_cost'), 2, ',', '.')))
                    ->schema([
                        TextEntry::make('preview')
                            ->hiddenLabel()
                            ->state(fn (Get $get) => self::preview($get('margin_percent'), $get('min_margin_amount'), $get('rounding'))),
                    ]),
            ]);
    }

    public static function preview(mixed $margin, mixed $min, mixed $rounding): HtmlString
    {
        if (! is_numeric($margin) || ! is_numeric($min) || ! is_string($rounding)) {
            return new HtmlString('<span class="text-gray-500">Marj ve min. kârı gir.</span>');
        }

        $calc = app(PriceCalculator::class);
        $tl = fn ($v) => number_format((float) (string) $v, 2, ',', '.').' TL';

        $rows = '';
        foreach (self::SAMPLE_COSTS as $cost) {
            $price = BigDecimal::of($calc->priceWithRule($cost, [
                'margin_percent' => $margin, 'min_margin_amount' => $min, 'rounding' => $rounding,
            ]));
            $net = $calc->netProfit($price, $cost);
            $plain = $calc->round(BigDecimal::of($cost)->multipliedBy(BigDecimal::of((string) $margin)->dividedBy(100, 6)->plus(1)), $rounding);
            $floor = $price->isGreaterThan($plain);
            $td = 'style="padding:6px 28px 6px 0;border-top:1px solid rgba(128,128,128,.2)"';
            $rows .= sprintf('<tr><td %1$s>%2$s</td><td %1$s><strong>%3$s</strong></td><td %1$s>%4$s</td><td %1$s><span style="opacity:.6;font-size:12px">%5$s</span></td></tr>', $td,
                $tl($cost), $tl($price), $tl($net->toScale(2, RoundingMode::HalfUp)), implode(' · ', array_filter([
                    $floor ? 'min. kâr tabanı devrede' : null,
                    $calc->bearsShipping($price) ? 'ücretsiz kargo (bizden)' : 'kargo müşteriden',
                ])));
        }

        $th = 'style="padding:0 28px 6px 0;text-align:left;font-weight:500;opacity:.7"';

        return new HtmlString('<table style="font-size:14px;font-variant-numeric:tabular-nums"><thead><tr>'
            ."<th {$th}>Alış (KDV dahil)</th><th {$th}>Satış</th><th {$th}>Net kâr</th><th {$th}></th></tr></thead><tbody>".$rows.'</tbody></table>');
    }
}
