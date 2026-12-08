<?php

namespace App\Filament\Resources\CategoryMaps\Schemas;

use App\Domain\Catalog\Models\Category;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class CategoryMapForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('source_path')
                    ->label('Tedarikçi kategorisi')
                    ->disabled()
                    ->dehydrated(false),
                self::categorySelect('category_id'),
            ])
            ->columns(1);
    }

    public static function categorySelect(string $name): Select
    {
        return Select::make($name)
            ->label('Bizim kategori')
            ->placeholder('— Eşleşmedi —')
            ->options(fn () => Category::breadcrumbOptions())
            ->searchable();
    }
}
