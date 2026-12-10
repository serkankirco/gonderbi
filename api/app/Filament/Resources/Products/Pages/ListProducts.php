<?php

namespace App\Filament\Resources\Products\Pages;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use App\Filament\Resources\Products\ProductResource;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListProducts extends ListRecords
{
    protected static string $resource = ProductResource::class;

    public function getTabs(): array
    {
        $count = fn (?ProductStatus $s) => Product::when($s, fn ($q) => $q->where('status', $s))->count();

        return [
            'all' => Tab::make('Tümü')->badge(fn () => number_format($count(null), 0, ',', '.')),
            'active' => Tab::make('Yayında')->badge(fn () => number_format($count(ProductStatus::Active), 0, ',', '.'))
                ->badgeColor('success')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', ProductStatus::Active)),
            'draft' => Tab::make('Taslak')->badge(fn () => number_format($count(ProductStatus::Draft), 0, ',', '.'))
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', ProductStatus::Draft)),
            'passive' => Tab::make('Pasif')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', ProductStatus::Passive)),
        ];
    }
}
