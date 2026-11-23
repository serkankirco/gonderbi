<?php

namespace App\Filament\Resources\Categories\Tables;

use App\Domain\Catalog\Models\Category;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class CategoriesTable
{
    public static function configure(Table $table): Table
    {
        // Tam yolu tek sorguda çöz (N+1 yok)
        $names = null;
        $fullPath = function (Category $c) use (&$names): string {
            $names ??= Category::pluck('name', 'id');

            return collect(explode('/', $c->path))->map(fn ($id) => $names[(int) $id] ?? '?')->implode(' › ');
        };

        return $table
            ->defaultSort('path')
            ->columns([
                TextColumn::make('path')
                    ->label('Kategori')
                    ->formatStateUsing(fn ($state, Category $record) => $fullPath($record))
                    ->searchable(query: fn (Builder $q, string $search) => $q->where('name', 'ilike', "%{$search}%"))
                    ->sortable(),
                TextColumn::make('slug')
                    ->label('Slug')
                    ->color('gray')
                    ->toggleable(),
                TextColumn::make('products_count')
                    ->label('Ürün')
                    ->counts('products')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('position')
                    ->label('Sıra')
                    ->numeric()
                    ->sortable(),
                ToggleColumn::make('is_active')
                    ->label('Aktif'),
                TextColumn::make('updated_at')
                    ->label('Güncellendi')
                    ->since()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('root')
                    ->label('Ana kategori')
                    ->options(fn () => Category::roots()->orderBy('position')->pluck('name', 'id'))
                    ->query(fn (Builder $q, array $data) => $data['value']
                        ? $q->where(fn ($w) => $w->where('path', (string) $data['value'])
                            ->orWhere('path', 'like', "{$data['value']}/%"))
                        : $q),
                TernaryFilter::make('is_active')->label('Aktif'),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
