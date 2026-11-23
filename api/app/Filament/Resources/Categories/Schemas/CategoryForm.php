<?php

namespace App\Filament\Resources\Categories\Schemas;

use App\Domain\Catalog\Models\Category;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class CategoryForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('parent_id')
                    ->label('Üst kategori')
                    ->placeholder('— Kök kategori —')
                    ->relationship(
                        'parent',
                        'name',
                        // Kendisi ve alt ağacı üst kategori olamaz (döngü)
                        fn (Builder $query, ?Category $record) => $record
                            ? $query->whereKeyNot($record->id)->where('path', 'not like', "{$record->path}/%")
                            : $query,
                    )
                    ->getOptionLabelFromRecordUsing(fn (Category $c) => $c->breadcrumb())
                    ->searchable()
                    ->preload(),
                TextInput::make('name')
                    ->label('Ad')
                    ->required()
                    ->maxLength(255)
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn (Set $set, ?string $state, string $operation) => $operation === 'create'
                        ? $set('slug', Str::slug((string) $state))
                        : null),
                TextInput::make('slug')
                    ->label('URL (slug)')
                    ->required()
                    ->maxLength(255)
                    ->alphaDash()
                    ->unique(
                        ignoreRecord: true,
                        modifyRuleUsing: fn ($rule, callable $get) => $rule->where('parent_id', $get('parent_id')),
                    ),
                TextInput::make('position')
                    ->label('Sıra')
                    ->numeric()
                    ->minValue(0)
                    ->default(0),
                Toggle::make('is_active')
                    ->label('Aktif')
                    ->default(true),
            ]);
    }
}
