<?php

namespace App\Filament\Resources\AttributeMaps\Tables;

use App\Domain\Supply\Jobs\ReapplyAttributeMaps;
use App\Domain\Supply\Models\AttributeMap;
use App\Domain\Supply\Models\Supplier;
use App\Domain\Supply\Services\OptionNormalizer;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AttributeMapsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('supplier')->whereNotNull('source_value')
                ->addSelect(['offers_count' => DB::table('supplier_offers')->selectRaw('count(*)')
                    ->whereColumn('supplier_offers.supplier_id', 'attribute_maps.supplier_id')
                    ->whereRaw('supplier_offers.source_options ->> attribute_maps.source_key = attribute_maps.source_value')]))
            ->defaultSort('source_value')
            ->description('Boş bırakılan değer otomatik temizlenir (ör. "SİYAH" → "Siyah", "XXL" → "2XL"). Değişiklik varyantlara birkaç saniyede uygulanır.')
            ->columns([
                TextColumn::make('supplier.name')->label('Tedarikçi')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('source_key')->label('Özellik')->badge()->sortable(),
                TextColumn::make('source_value')->label('Tedarikçi değeri')->searchable()->sortable(),
                TextColumn::make('offers_count')->label('Ürün')->numeric()->sortable(),
                TextColumn::make('result')
                    ->label('Sitede görünen')
                    ->state(fn (AttributeMap $r) => filled($r->target_value) ? $r->target_value : OptionNormalizer::auto($r->source_key, $r->source_value))
                    ->description(fn (AttributeMap $r) => filled($r->target_value) ? 'elle' : 'otomatik')
                    ->badge()
                    ->color(fn (AttributeMap $r) => filled($r->target_value) ? 'success' : 'gray'),
            ])
            ->filters([
                SelectFilter::make('source_key')->label('Özellik')
                    ->options(fn () => AttributeMap::distinct()->orderBy('source_key')->pluck('source_key', 'source_key')),
                TernaryFilter::make('manual')->label('Eşleme')
                    ->trueLabel('Elle eşlenmiş')->falseLabel('Otomatik')
                    ->queries(
                        true: fn (Builder $query) => $query->whereNotNull('target_value')->where('target_value', '!=', ''),
                        false: fn (Builder $query) => $query->where(fn ($q) => $q->whereNull('target_value')->orWhere('target_value', '')),
                    ),
                SelectFilter::make('supplier_id')->label('Tedarikçi')
                    ->options(fn () => Supplier::orderBy('name')->pluck('name', 'id')),
            ])
            ->recordActions([
                Action::make('map')
                    ->label('Eşle')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->modalWidth('md')
                    ->modalDescription(fn (AttributeMap $record) => "{$record->source_key}: {$record->source_value}")
                    ->fillForm(fn (AttributeMap $record) => ['target_value' => $record->target_value])
                    ->schema([self::valueInput()])
                    ->action(fn (AttributeMap $record, array $data) => self::save(collect([$record]), $data['target_value'] ?? null)),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('set_value')
                        ->label('Seçilenleri tek değere eşle')
                        ->icon(Heroicon::OutlinedArrowsPointingIn)
                        ->schema([self::valueInput()->required()])
                        ->action(fn (Collection $records, array $data) => self::save($records, $data['target_value']))
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('reset')
                        ->label('Otomatiğe döndür')
                        ->icon(Heroicon::OutlinedArrowUturnLeft)
                        ->requiresConfirmation()
                        ->action(fn (Collection $records) => self::save($records, null))
                        ->deselectRecordsAfterCompletion(),
                ]),
            ]);
    }

    private static function valueInput(): TextInput
    {
        return TextInput::make('target_value')
            ->label('Sitede görünecek değer')
            ->placeholder('Boş = otomatik')
            ->maxLength(255);
    }

    private static function save(Collection $records, ?string $value): void
    {
        $value = filled($value) ? trim($value) : null;
        AttributeMap::whereKey($records->modelKeys())->update(['target_value' => $value]);

        $records->pluck('supplier_id')->unique()->each(fn ($id) => ReapplyAttributeMaps::dispatch($id)->afterCommit());

        Notification::make()->success()->title("{$records->count()} değer kaydedildi")
            ->body('Varyantlara uygulanıyor.')->send();
    }
}
