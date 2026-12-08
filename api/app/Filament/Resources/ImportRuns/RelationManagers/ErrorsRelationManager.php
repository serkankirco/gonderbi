<?php

namespace App\Filament\Resources\ImportRuns\RelationManagers;

use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class ErrorsRelationManager extends RelationManager
{
    protected static string $relationship = 'errors';

    protected static ?string $title = 'Hatalı ürünler';

    protected static ?string $modelLabel = 'Hata';

    public const CODES = [
        'missing_sku' => 'Stok kodu yok',
        'missing_title' => 'Ürün adı yok',
        'unsupported_currency' => 'Para birimi desteklenmiyor',
        'invalid_vat' => 'Geçersiz KDV',
        'invalid_price' => 'Fiyat yok / geçersiz',
        'invalid_stock' => 'Stok yok / geçersiz',
        'processing_error' => 'İşleme hatası',
    ];

    public function isReadOnly(): bool
    {
        return true;
    }

    public function infolist(Schema $schema): Schema
    {
        return $schema->components([
            TextEntry::make('supplier_sku')->label('Stok kodu')->placeholder('—'),
            TextEntry::make('code')->label('Kod')->formatStateUsing(fn ($state) => self::CODES[$state] ?? $state)->badge(),
            TextEntry::make('message')->label('Mesaj')->columnSpanFull(),
            TextEntry::make('payload.xml')->label('Ham XML')->fontFamily('mono')->columnSpanFull()
                ->formatStateUsing(fn ($state) => e(mb_substr((string) $state, 0, 5000)))->html()
                ->extraAttributes(['class' => 'whitespace-pre-wrap text-xs']),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('supplier_sku')
            ->defaultSort('id')
            ->columns([
                TextColumn::make('supplier_sku')->label('Stok kodu')->searchable()->placeholder('—')->copyable(),
                TextColumn::make('code')->label('Hata')->badge()->color('danger')
                    ->formatStateUsing(fn ($state) => self::CODES[$state] ?? $state),
                TextColumn::make('message')->label('Mesaj')->limit(80)->wrap(),
            ])
            ->filters([
                SelectFilter::make('code')->label('Hata')->options(self::CODES),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }
}
