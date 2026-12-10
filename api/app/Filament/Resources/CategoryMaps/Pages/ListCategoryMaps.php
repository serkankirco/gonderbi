<?php

namespace App\Filament\Resources\CategoryMaps\Pages;

use App\Domain\Supply\Jobs\SuggestCategoryMaps;
use App\Domain\Supply\Models\CategoryMap;
use App\Domain\Supply\Models\Supplier;
use App\Domain\Supply\Services\CategoryMapService;
use App\Filament\Resources\CategoryMaps\CategoryMapResource;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListCategoryMaps extends ListRecords
{
    protected static string $resource = CategoryMapResource::class;

    protected function getHeaderActions(): array
    {
        $configured = filled(config('services.anthropic.key'));

        return [
            Action::make('adopt')
                ->label('Feed kategorilerini aynen al')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('success')
                ->modalHeading('Feed kategorilerini aynen al')
                ->modalDescription(fn () => CategoryMap::whereNull('category_id')->count()
                    .' eşlenmemiş tedarikçi kategorisi, aynı isim ve hiyerarşiyle bizim kategori ağacına açılıp eşlenecek. Mevcut eşleşmelere dokunulmaz.')
                ->schema([
                    Select::make('supplier_id')->label('Tedarikçi')
                        ->options(Supplier::orderBy('name')->pluck('name', 'id'))
                        ->placeholder('Hepsi'),
                    Toggle::make('auto')->label('Bundan sonra gelen yeni kategoriler de otomatik açılsın')->default(true),
                ])
                ->modalSubmitActionLabel('Aktar')
                ->action(function (array $data) {
                    $supplierId = filled($data['supplier_id'] ?? null) ? (int) $data['supplier_id'] : null;
                    if ($data['auto'] ?? false) {
                        Supplier::when($supplierId, fn ($q) => $q->whereKey($supplierId))->update(['adopt_categories' => true]);
                    }
                    $r = app(CategoryMapService::class)->adoptAll($supplierId, auth()->id());
                    Notification::make()->success()->title("{$r['maps']} kategori aktarıldı")
                        ->body("{$r['products']} ürünün kategorisi güncellendi.")->send();
                }),
            Action::make('suggest')
                ->label('AI ile öner')
                ->icon(Heroicon::OutlinedSparkles)
                ->disabled(! $configured)
                ->tooltip($configured ? null : 'Sunucuda ANTHROPIC_API_KEY tanımlı değil')
                ->modalHeading('AI kategori önerisi')
                ->modalDescription(fn () => SuggestCategoryMaps::pendingQuery()->count()
                    .' bekleyen kategori için öneri üretilecek. Öneriler onaylanmadan uygulanmaz; birkaç dakika sürebilir, sonra sayfayı yenile.')
                ->schema([
                    Toggle::make('redo')->label('Önerisi olanları da yeniden öner'),
                ])
                ->modalSubmitActionLabel('Başlat')
                ->action(function (array $data) {
                    SuggestCategoryMaps::dispatch(null, (bool) ($data['redo'] ?? false));
                    Notification::make()->success()->title('Öneri işi başlatıldı')->send();
                }),
        ];
    }
}
