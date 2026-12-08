<?php

namespace App\Filament\Resources\PriceRules;

use App\Domain\Pricing\Models\PriceRule;
use App\Filament\Resources\PriceRules\Pages\CreatePriceRule;
use App\Filament\Resources\PriceRules\Pages\EditPriceRule;
use App\Filament\Resources\PriceRules\Pages\ListPriceRules;
use App\Filament\Resources\PriceRules\Schemas\PriceRuleForm;
use App\Filament\Resources\PriceRules\Tables\PriceRulesTable;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class PriceRuleResource extends Resource
{
    protected static ?string $model = PriceRule::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptPercent;

    protected static string|UnitEnum|null $navigationGroup = 'Fiyatlandırma';

    protected static ?string $navigationLabel = 'Fiyat kuralları';

    protected static ?string $modelLabel = 'Fiyat kuralı';

    protected static ?string $pluralModelLabel = 'Fiyat kuralları';

    /** Marj kararı: admin + operasyon */
    public static function canViewAny(): bool
    {
        return (bool) auth()->user()?->hasAnyRole(['admin', 'operasyon']);
    }

    /** Genel kural silinmez/kapatılmaz: yedek kural, yoksa config varsayılanına sessizce düşülür */
    public static function canDelete(Model $record): bool
    {
        return $record->scope !== 'global';
    }

    public static function form(Schema $schema): Schema
    {
        return PriceRuleForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return PriceRulesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPriceRules::route('/'),
            'create' => CreatePriceRule::route('/create'),
            'edit' => EditPriceRule::route('/{record}/edit'),
        ];
    }
}
