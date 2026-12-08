<?php

namespace App\Filament\Resources\CategoryMaps;

use App\Domain\Supply\Models\CategoryMap;
use App\Filament\Resources\CategoryMaps\Pages\ListCategoryMaps;
use App\Filament\Resources\CategoryMaps\Schemas\CategoryMapForm;
use App\Filament\Resources\CategoryMaps\Tables\CategoryMapsTable;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/** Tedarikçi kategori yolu → bizim kategori. Kayıtları motor açar, admin eşler. */
class CategoryMapResource extends Resource
{
    protected static ?string $model = CategoryMap::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowsRightLeft;

    protected static string|UnitEnum|null $navigationGroup = 'Tedarik';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Kategori eşleştirme';

    protected static ?string $modelLabel = 'Kategori eşleşmesi';

    protected static ?string $pluralModelLabel = 'Kategori eşleşmeleri';

    protected static ?string $recordTitleAttribute = 'source_path';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $n = CategoryMap::whereNull('category_id')->count();

        return $n > 0 ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function form(Schema $schema): Schema
    {
        return CategoryMapForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return CategoryMapsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCategoryMaps::route('/'),
        ];
    }
}
