<?php

namespace App\Filament\Resources\PriceRules\Tables;

use App\Domain\Pricing\Models\PriceRule;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class PriceRulesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            // Öncelik sırasıyla: tedarikçi, marka, kategori, genel
            ->modifyQueryUsing(fn (Builder $query) => $query->orderByRaw("CASE scope WHEN 'supplier' THEN 1 WHEN 'brand' THEN 2 WHEN 'category' THEN 3 ELSE 4 END")->orderByDesc('priority'))
            ->description('Kural kaydedilince tüm vitrin fiyatları arka planda yeniden hesaplanır (birkaç dakika).')
            ->columns([
                TextColumn::make('scope')->label('Kapsam')->badge()
                    ->formatStateUsing(fn (string $state) => PriceRule::SCOPES[$state] ?? $state)
                    ->color(fn (string $state) => $state === 'global' ? 'gray' : 'primary'),
                TextColumn::make('target')->label('Hedef')->state(fn (PriceRule $r) => $r->targetLabel())->wrap(),
                TextColumn::make('margin_percent')->label('Marj')
                    ->formatStateUsing(fn ($state) => '%'.rtrim(rtrim(number_format((float) $state, 2, ',', ''), '0'), ',')),
                TextColumn::make('min_margin_amount')->label('Min. kâr')
                    ->formatStateUsing(fn ($state) => number_format((float) $state, 2, ',', '.').' TL'),
                TextColumn::make('rounding')->label('Yuvarlama'),
                TextColumn::make('priority')->label('Öncelik')->toggleable(isToggledHiddenByDefault: true),
                ToggleColumn::make('is_active')->label('Aktif')
                    ->disabled(fn (PriceRule $r) => $r->scope === 'global'),
                TextColumn::make('updated_at')->label('Güncellendi')->since()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('scope')->label('Kapsam')->options(PriceRule::SCOPES),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }
}
