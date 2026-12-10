<?php

namespace App\Filament\Resources\CategoryMaps\Tables;

use App\Domain\Catalog\Models\Category;
use App\Domain\Supply\Models\CategoryMap;
use App\Domain\Supply\Models\Supplier;
use App\Domain\Supply\Services\CategoryMapService;
use App\Filament\Resources\CategoryMaps\Schemas\CategoryMapForm;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class CategoryMapsTable
{
    public const HIGH_CONFIDENCE = 0.8;

    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['supplier'])->withCount('offers'))
            ->defaultSort('source_path')
            ->description('Onaylanan kategori, bu tedarikçi kategorisinden gelen ürünlere hemen yazılır. AI önerisi onaysız uygulanmaz.')
            ->columns([
                TextColumn::make('supplier.name')->label('Tedarikçi')->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('source_path')->label('Tedarikçi kategorisi')->searchable()->sortable()->wrap(),
                TextColumn::make('offers_count')->label('Ürün')->numeric()->sortable()
                    ->tooltip('Bu kategoriden gelen tedarikçi teklifi sayısı (tam senkronda dolar)'),
                TextColumn::make('suggestion')
                    ->label('AI önerisi')
                    ->state(fn (CategoryMap $r) => match (true) {
                        $r->suggested_category_id !== null => self::paths()[$r->suggested_category_id] ?? '#'.$r->suggested_category_id,
                        filled($r->suggested_path) => 'Yeni: '.$r->suggested_path,
                        $r->suggested_at !== null => 'Öneri yok',
                        default => null,
                    })
                    ->description(fn (CategoryMap $r) => $r->suggestion_reason)
                    ->placeholder('—')
                    ->badge()
                    ->color(fn (CategoryMap $r) => match (true) {
                        $r->suggested_category_id !== null => 'info',
                        filled($r->suggested_path) => 'primary',
                        default => 'gray',
                    })
                    ->wrap(),
                TextColumn::make('suggestion_confidence')
                    ->label('Güven')
                    ->formatStateUsing(fn ($state) => '%'.round($state * 100))
                    ->badge()
                    ->color(fn ($state) => $state >= self::HIGH_CONFIDENCE ? 'success' : ($state >= 0.5 ? 'warning' : 'danger'))
                    ->placeholder('—')
                    ->sortable(),
                TextColumn::make('category_id')
                    ->label('Bizim kategori')
                    ->formatStateUsing(fn ($state) => self::paths()[$state] ?? '#'.$state)
                    ->placeholder('Eşleşme bekliyor')
                    ->badge()
                    ->color(fn (CategoryMap $r) => $r->category_id ? 'success' : 'warning')
                    ->wrap(),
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
                SelectFilter::make('suggestion')
                    ->label('AI önerisi')
                    ->options([
                        'high' => 'Yüksek güven (≥ %'.(self::HIGH_CONFIDENCE * 100).')',
                        'low' => 'Düşük güven',
                        'existing' => 'Mevcut kategoriye',
                        'new' => 'Yeni kategori açacak',
                        'none' => 'Önerisi yok',
                    ])
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        'high' => $query->where('suggestion_confidence', '>=', self::HIGH_CONFIDENCE),
                        'low' => $query->where('suggestion_confidence', '<', self::HIGH_CONFIDENCE),
                        'existing' => $query->whereNotNull('suggested_category_id'),
                        'new' => $query->whereNotNull('suggested_path'),
                        'none' => $query->whereNull('suggested_category_id')->whereNull('suggested_path'),
                        default => $query,
                    }),
                SelectFilter::make('supplier_id')
                    ->label('Tedarikçi')
                    ->options(fn () => Supplier::orderBy('name')->pluck('name', 'id')),
            ])
            ->recordActions([
                Action::make('accept')
                    ->label('Onayla')
                    ->icon(Heroicon::OutlinedCheck)
                    ->color('success')
                    ->visible(fn (CategoryMap $record) => $record->category_id === null && $record->hasSuggestion())
                    ->requiresConfirmation(fn (CategoryMap $record) => filled($record->suggested_path))
                    ->modalDescription(fn (CategoryMap $record) => filled($record->suggested_path)
                        ? "Yeni kategori açılacak: {$record->suggested_path}" : null)
                    ->action(function (CategoryMap $record) {
                        $n = app(CategoryMapService::class)->acceptSuggestion($record, auth()->id());
                        self::paths(reset: true);
                        Notification::make()->success()->title('Eşlendi')->body("{$n} ürünün kategorisi güncellendi.")->send();
                    }),
                Action::make('map')
                    ->label('Eşle')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->modalWidth('lg')
                    ->fillForm(fn (CategoryMap $record) => [
                        'category_id' => $record->category_id ?? $record->suggested_category_id,
                    ])
                    ->schema([CategoryMapForm::categorySelect('category_id')])
                    ->modalDescription(fn (CategoryMap $record) => $record->source_path)
                    ->action(function (CategoryMap $record, array $data) {
                        $n = app(CategoryMapService::class)->confirm($record, $data['category_id'] ?? null, auth()->id());
                        Notification::make()->success()->title('Kaydedildi')->body("{$n} ürünün kategorisi güncellendi.")->send();
                    }),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('accept_suggestions')
                        ->label('Önerileri onayla')
                        ->icon(Heroicon::OutlinedCheck)
                        ->requiresConfirmation()
                        ->modalDescription('Seçilenlerden önerisi olanlar onaylanır; "Yeni:" önerileri için kategoriler açılır.')
                        ->action(function (Collection $records) {
                            $svc = app(CategoryMapService::class);
                            $maps = $records->filter(fn (CategoryMap $m) => $m->category_id === null && $m->hasSuggestion());
                            $products = $maps->sum(fn (CategoryMap $m) => $svc->acceptSuggestion($m, auth()->id()));
                            Notification::make()->success()->title("{$maps->count()} eşleşme onaylandı")
                                ->body("{$products} ürünün kategorisi güncellendi.")->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('adopt')
                        ->label('Aynen bizim kategori yap')
                        ->icon(Heroicon::OutlinedArrowDownTray)
                        ->requiresConfirmation()
                        ->modalDescription('Seçilen tedarikçi kategorileri aynı isim ve hiyerarşiyle bizim ağaca açılıp eşlenir.')
                        ->action(function (Collection $records) {
                            $svc = app(CategoryMapService::class);
                            $products = $records->sum(fn (CategoryMap $m) => $svc->adopt($m, auth()->id()));
                            self::paths(true);
                            Notification::make()->success()->title("{$records->count()} kategori aktarıldı")
                                ->body("{$products} ürünün kategorisi güncellendi.")->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('assign')
                        ->label('Seçilenleri kategoriye ata')
                        ->schema([CategoryMapForm::categorySelect('category_id')->required()])
                        ->action(function (Collection $records, array $data) {
                            $svc = app(CategoryMapService::class);
                            $products = $records->sum(fn (CategoryMap $m) => $svc->confirm($m, (int) $data['category_id'], auth()->id()));
                            Notification::make()->success()->title("{$records->count()} eşleşme kaydedildi")
                                ->body("{$products} ürünün kategorisi güncellendi.")->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                ]),
            ]);
    }

    /** @return array<int,string> */
    private static function paths(bool $reset = false): array
    {
        static $paths = null;
        if ($reset) {
            $paths = null;
        }

        return $paths ??= Category::breadcrumbOptions();
    }
}
