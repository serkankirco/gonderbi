<?php

namespace App\Filament\Resources\CategoryMaps\Tables;

use App\Domain\Catalog\Models\Category;
use App\Domain\Supply\Models\CategoryMap;
use App\Domain\Supply\Models\Supplier;
use App\Filament\Resources\CategoryMaps\Schemas\CategoryMapForm;
use Filament\Actions\BulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class CategoryMapsTable
{
    public static function configure(Table $table): Table
    {
        $confirm = fn (array $data) => $data + [
            'confirmed_by' => filled($data['category_id'] ?? null) ? auth()->id() : null,
            'confirmed_at' => filled($data['category_id'] ?? null) ? now() : null,
        ];

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['supplier', 'category']))
            ->defaultSort('source_path')
            ->description('Eşlenen kategori, ürünlere bir sonraki tam senkronda uygulanır. Eşleşmeyen ürünler taslak kalır.')
            ->columns([
                TextColumn::make('supplier.name')->label('Tedarikçi')->sortable(),
                TextColumn::make('source_path')->label('Tedarikçi kategorisi')->searchable()->sortable()->wrap(),
                TextColumn::make('category.name')
                    ->label('Bizim kategori')
                    ->formatStateUsing(function ($state, CategoryMap $r) {
                        static $paths = null;
                        $paths ??= Category::breadcrumbOptions();

                        return $paths[$r->category_id] ?? $state;
                    })
                    ->placeholder('Eşleşme bekliyor')
                    ->badge()
                    ->color(fn (CategoryMap $r) => $r->category_id ? 'success' : 'warning'),
                TextColumn::make('confirmed_at')->label('Onay')->since()->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                TernaryFilter::make('mapped')
                    ->label('Durum')
                    ->placeholder('Tümü')
                    ->trueLabel('Eşlenmiş')
                    ->falseLabel('Eşleşme bekleyen')
                    ->default(false)
                    ->queries(
                        true: fn (Builder $query) => $query->whereNotNull('category_id'),
                        false: fn (Builder $query) => $query->whereNull('category_id'),
                    ),
                SelectFilter::make('supplier_id')
                    ->label('Tedarikçi')
                    ->options(fn () => Supplier::orderBy('name')->pluck('name', 'id')),
            ])
            ->recordActions([
                EditAction::make()
                    ->label('Eşle')
                    ->modalWidth('lg')
                    ->mutateDataUsing($confirm),
            ])
            ->toolbarActions([
                BulkAction::make('assign')
                    ->label('Seçilenleri kategoriye ata')
                    ->schema([CategoryMapForm::categorySelect('category_id')->required()])
                    ->action(fn (Collection $records, array $data) => CategoryMap::whereKey($records->modelKeys())->update($confirm($data)))
                    ->deselectRecordsAfterCompletion(),
            ]);
    }
}
