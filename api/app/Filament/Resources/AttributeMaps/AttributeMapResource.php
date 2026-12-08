<?php

namespace App\Filament\Resources\AttributeMaps;

use App\Domain\Supply\Models\AttributeMap;
use App\Filament\Resources\AttributeMaps\Pages\ListAttributeMaps;
use App\Filament\Resources\AttributeMaps\Tables\AttributeMapsTable;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/** Varyant seçenek değerleri (renk, beden): tedarikçi yazımı → bizim yazım. */
class AttributeMapResource extends Resource
{
    protected static ?string $model = AttributeMap::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSwatch;

    protected static string|UnitEnum|null $navigationGroup = 'Tedarik';

    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'Özellik eşleştirme';

    protected static ?string $modelLabel = 'Özellik eşleşmesi';

    protected static ?string $pluralModelLabel = 'Özellik eşleşmeleri';

    public static function canViewAny(): bool
    {
        return (bool) auth()->user()?->hasAnyRole(['admin', 'operasyon']);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return AttributeMapsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAttributeMaps::route('/'),
        ];
    }
}
