<?php

namespace App\Filament\Resources\ContentRewrites;

use App\Domain\Catalog\Models\Product;
use App\Filament\Resources\ContentRewrites\Pages\ListContentRewrites;
use App\Filament\Resources\ContentRewrites\Tables\ContentRewritesTable;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** AI metin taslakları: eski/yeni karşılaştır, onayla ya da reddet. */
class ContentRewriteResource extends Resource
{
    protected static ?string $model = Product::class;

    protected static ?string $slug = 'content-rewrites';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

    protected static string|UnitEnum|null $navigationGroup = 'Katalog';

    protected static ?string $navigationLabel = 'İçerik onayı';

    protected static ?string $modelLabel = 'İçerik taslağı';

    protected static ?string $pluralModelLabel = 'İçerik taslakları';

    public static function canViewAny(): bool
    {
        return (bool) auth()->user()?->hasAnyRole(['admin', 'icerik']);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->whereNotNull('rewrite_status');
    }

    public static function getNavigationBadge(): ?string
    {
        $n = Product::where('rewrite_status', 'ready')->count();

        return $n > 0 ? (string) $n : null;
    }

    public static function table(Table $table): Table
    {
        return ContentRewritesTable::configure($table);
    }

    public static function getPages(): array
    {
        return ['index' => ListContentRewrites::route('/')];
    }
}
