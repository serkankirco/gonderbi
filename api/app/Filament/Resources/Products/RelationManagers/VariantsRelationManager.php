<?php

namespace App\Filament\Resources\Products\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Varyant fiyat/stoğu tekliflerden hesaplanır (CLAUDE.md §4): burada sadece görüntülenir. */
class VariantsRelationManager extends RelationManager
{
    protected static string $relationship = 'variants';

    protected static ?string $title = 'Varyantlar';

    public static function getBadge(Model $ownerRecord, string $pageClass): ?string
    {
        return (string) $ownerRecord->variants()->count();
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount('offers'))
            ->defaultSort('id')
            ->description('Fiyat ve stok, satılabilir teklifler arasından en uygun olandan otomatik hesaplanır.')
            ->columns([
                TextColumn::make('sku')->label('SKU')->copyable()->searchable(),
                TextColumn::make('options')->label('Seçenekler')
                    ->state(fn ($record) => collect($record->options ?? [])->map(fn ($v, $k) => "{$k}: {$v}")->implode(' · ') ?: '—'),
                TextColumn::make('gtin')->label('Barkod')->placeholder('—')->toggleable(),
                TextColumn::make('price')->label('Fiyat')->money('TRY', locale: 'tr')->placeholder('—'),
                TextColumn::make('stock_cached')->label('Stok')->numeric(),
                IconColumn::make('is_active')->label('Satışta')->boolean(),
                TextColumn::make('offers_count')->label('Teklif')->numeric(),
            ]);
    }
}
