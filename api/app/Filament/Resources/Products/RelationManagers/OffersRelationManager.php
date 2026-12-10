<?php

namespace App\Filament\Resources\Products\RelationManagers;

use App\Domain\Supply\Models\SupplierOffer;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Tedarikçi teklifleri: maliyet, stok, tazelik. Import yönetir, salt okunur. */
class OffersRelationManager extends RelationManager
{
    protected static string $relationship = 'offers';

    protected static ?string $title = 'Tedarikçi teklifleri';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['supplier:id,name', 'variant:id,sku']))
            ->defaultSort('cost_price')
            ->columns([
                TextColumn::make('supplier.name')->label('Tedarikçi'),
                TextColumn::make('variant.sku')->label('Varyant'),
                TextColumn::make('supplier_sku')->label('Tedarikçi kodu')->copyable(),
                TextColumn::make('cost_price')->label('Maliyet (KDV dahil)')->money('TRY', locale: 'tr')->sortable(),
                TextColumn::make('stock')->label('Stok')->numeric()->sortable(),
                TextColumn::make('last_seen_at')->label('Son görülme')->since()
                    ->color(fn (SupplierOffer $r) => $r->last_seen_at?->lt(now()->subMinutes(SupplierOffer::STALE_AFTER_MINUTES)) ? 'danger' : null),
                IconColumn::make('is_active')->label('Aktif')->boolean(),
                TextColumn::make('review_reason')->label('İnceleme')->badge()->color('danger')->placeholder('—')
                    ->formatStateUsing(fn ($state) => $state === 'price_jump' ? 'Fiyat sıçraması' : $state),
            ]);
    }
}
