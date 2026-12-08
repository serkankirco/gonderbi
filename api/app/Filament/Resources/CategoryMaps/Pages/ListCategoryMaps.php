<?php

namespace App\Filament\Resources\CategoryMaps\Pages;

use App\Domain\Supply\Jobs\SuggestCategoryMaps;
use App\Filament\Resources\CategoryMaps\CategoryMapResource;
use Filament\Actions\Action;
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
