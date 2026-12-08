<?php

namespace App\Filament\Resources\Suppliers\Tables;

use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;

class SuppliersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label('Ad')->searchable()->sortable(),
                TextColumn::make('feeds_count')->label('Feed')->counts('feeds')->numeric(),
                TextColumn::make('active_offers_count')
                    ->label('Aktif teklif')
                    ->counts(['offers as active_offers_count' => fn ($q) => $q->where('is_active', true)])
                    ->numeric()
                    ->sortable(),
                TextColumn::make('sla_hours')->label('SLA (saat)')->numeric()->sortable(),
                TextColumn::make('order_channel')->label('Sipariş iletimi')->badge(),
                ToggleColumn::make('is_active')->label('Aktif'),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }
}
