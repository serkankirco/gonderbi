<?php

namespace App\Filament\Resources\Products\Tables;

use App\Domain\Catalog\Enums\ContentSource;
use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Jobs\RewriteProductContent;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Services\ProductPublisher;
use App\Filament\Resources\CategoryMaps\Schemas\CategoryMapForm;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class ProductsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->with(['brand:id,name', 'productImages'])
                ->withCount('variants')
                ->withMin(['variants as price_min' => fn ($q) => $q->where('is_active', true)], 'price')
                ->withSum(['variants as stock_total' => fn ($q) => $q->where('is_active', true)], 'stock_cached'))
            ->defaultSort('id', 'desc')
            ->columns([
                ImageColumn::make('cover')->label('')
                    ->state(fn (Product $r) => $r->coverUrl(fallback: true))
                    ->imageSize(48)
                    ->extraImgAttributes(['loading' => 'lazy', 'style' => 'object-fit:contain;background:#fff;border-radius:6px']),
                TextColumn::make('title')->label('Ürün')
                    ->description(fn (Product $r) => collect([$r->brand?->name, $r->model_code])->filter()->implode(' · '))
                    ->wrap()->lineClamp(2)
                    ->searchable(query: fn (Builder $query, string $search) => self::search($query, $search))
                    ->sortable(),
                TextColumn::make('category_id')->label('Kategori')
                    ->formatStateUsing(fn ($state) => self::paths()[$state] ?? '—')
                    ->placeholder('Eşleşme bekliyor')
                    ->color(fn (Product $r) => $r->category_id ? null : 'warning')
                    ->wrap()->size('sm')
                    ->toggleable(),
                TextColumn::make('price_min')->label('Fiyat')->money('TRY', locale: 'tr')->sortable()->placeholder('—'),
                TextColumn::make('stock_total')->label('Stok')->numeric()->sortable()->placeholder('0')
                    ->color(fn ($state) => (int) $state > 0 ? null : 'danger'),
                TextColumn::make('variants_count')->label('Varyant')->numeric()->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('content_source')->label('Metin')->badge(),
                TextColumn::make('status')->label('Durum')->badge(),
                TextColumn::make('updated_at')->label('Güncellendi')->since()->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('category')->label('Kategori')
                    ->options(fn () => self::paths())
                    ->searchable()
                    ->query(fn (Builder $query, array $data) => filled($data['value'] ?? null)
                        ? self::inCategory($query, (int) $data['value']) : $query),
                SelectFilter::make('brand_id')->label('Marka')
                    ->relationship('brand', 'name')->searchable()->preload(),
                SelectFilter::make('content_source')->label('Metin')->options(ContentSource::class),
                TernaryFilter::make('in_stock')->label('Stok')
                    ->trueLabel('Stokta')->falseLabel('Stokta yok')
                    ->queries(
                        true: fn (Builder $query) => $query->whereHas('variants', fn ($q) => $q->where('is_active', true)->where('stock_cached', '>', 0)),
                        false: fn (Builder $query) => $query->whereDoesntHave('variants', fn ($q) => $q->where('is_active', true)->where('stock_cached', '>', 0)),
                    ),
                TernaryFilter::make('has_category')->label('Kategori durumu')
                    ->trueLabel('Kategorisi var')->falseLabel('Eşleşme bekliyor')
                    ->nullable()->attribute('category_id'),
                Filter::make('ready')->label('Yayına hazır taslaklar')
                    ->query(fn (Builder $query) => $query->where('status', ProductStatus::Draft)
                        ->whereNotNull('category_id')
                        ->where('content_source', '!=', ContentSource::Supplier)
                        ->whereHas('variants', fn ($q) => $q->where('is_active', true)->whereNotNull('price'))),
            ])
            ->recordActions([EditAction::make()->label('Düzenle')])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('publish')
                        ->label('Yayına al')
                        ->icon(Heroicon::OutlinedEye)
                        ->color('success')
                        ->requiresConfirmation()
                        ->modalDescription('Kategorisi, satılabilir varyantı ve özgün metni (AI/elle) olmayan ürünler atlanır.')
                        ->action(fn (Collection $records) => self::publish($records))
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('draft')
                        ->label('Taslağa çek')
                        ->icon(Heroicon::OutlinedEyeSlash)
                        ->requiresConfirmation()
                        ->action(fn (Collection $records) => self::setStatus($records, ProductStatus::Draft))
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('passive')
                        ->label('Pasife al')
                        ->icon(Heroicon::OutlinedArchiveBox)
                        ->color('danger')
                        ->requiresConfirmation()
                        ->modalDescription('Pasif ürünler aramadan ve vitrinden düşer.')
                        ->action(fn (Collection $records) => self::setStatus($records, ProductStatus::Passive))
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('category')
                        ->label('Kategori ata')
                        ->icon(Heroicon::OutlinedFolder)
                        ->schema([CategoryMapForm::categorySelect('category_id')->label('Kategori')->required()])
                        ->action(function (Collection $records, array $data) {
                            $records->each(fn (Product $p) => $p->update(['category_id' => (int) $data['category_id']]));
                            Notification::make()->success()->title("{$records->count()} ürünün kategorisi güncellendi")->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('rewrite')
                        ->label('AI ile metin yaz')
                        ->icon(Heroicon::OutlinedSparkles)
                        ->visible(fn () => filled(config('services.anthropic.key')))
                        ->requiresConfirmation()
                        ->modalDescription('Seçilenler için AI taslağı üretilir; onay "İçerik onayı" ekranında.')
                        ->action(function (Collection $records) {
                            $ids = $records->pluck('id');
                            $ids->chunk(RewriteProductContent::BATCH)->each(fn ($c) => RewriteProductContent::dispatch(
                                $c->values()->all(), config('services.anthropic.content_model'),
                            ));
                            Notification::make()->success()->title("{$ids->count()} ürün AI kuyruğuna alındı")->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                ]),
            ]);
    }

    public static function inCategory(Builder $query, int $categoryId): Builder
    {
        $path = Category::whereKey($categoryId)->value('path');

        return $query->whereIn('category_id', Category::query()
            ->where('id', $categoryId)->orWhere('path', 'like', "{$path}/%")->select('id'));
    }

    private static function search(Builder $query, string $search): Builder
    {
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $search).'%';

        return $query->where(fn ($q) => $q
            ->where('title', 'ilike', $like)
            ->orWhere('model_code', 'ilike', $like)
            ->orWhere('gtin', $search)
            ->when(ctype_digit($search) && strlen($search) < 10, fn ($q) => $q->orWhere('id', (int) $search))
            ->orWhereHas('variants', fn ($v) => $v->where('sku', 'ilike', $like)->orWhere('gtin', $search))
            ->orWhereHas('offers', fn ($o) => $o->where('supplier_sku', 'ilike', $like)));
    }

    private static function publish(Collection $records): void
    {
        $publisher = app(ProductPublisher::class);
        $skipped = [];
        $ok = 0;
        foreach ($records as $p) {
            $blockers = $publisher->blockers($p);
            if ($blockers === []) {
                $publisher->publish($p);
                $ok++;
            } else {
                foreach ($blockers as $b) {
                    $skipped[$b] = ($skipped[$b] ?? 0) + 1;
                }
            }
        }

        $body = collect($skipped)->map(fn ($n, $why) => "{$n} ürün: {$why}")->implode("\n");
        Notification::make()
            ->title("{$ok} ürün yayına alındı")
            ->body($body ? "Atlananlar:\n{$body}" : null)
            ->{$ok > 0 ? 'success' : 'warning'}()
            ->send();
    }

    private static function setStatus(Collection $records, ProductStatus $status): void
    {
        $records->each(fn (Product $p) => $p->update(['status' => $status]));
        Notification::make()->success()->title("{$records->count()} ürün: {$status->label()}")->send();
    }

    /** @return array<int,string> */
    private static function paths(): array
    {
        static $paths = null;

        return $paths ??= Category::breadcrumbOptions();
    }
}
