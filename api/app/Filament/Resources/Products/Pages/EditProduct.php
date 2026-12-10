<?php

namespace App\Filament\Resources\Products\Pages;

use App\Domain\Catalog\Enums\ContentSource;
use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Jobs\RewriteProductContent;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Services\ProductPublisher;
use App\Filament\Resources\Products\ProductResource;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class EditProduct extends EditRecord
{
    protected static string $resource = ProductResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('rewrite')
                ->label('AI ile metin yaz')
                ->icon(Heroicon::OutlinedSparkles)
                ->color('gray')
                ->visible(fn () => filled(config('services.anthropic.key')))
                ->requiresConfirmation()
                ->modalDescription('AI taslağı üretilir; onay "İçerik onayı" ekranında. Mevcut metin değişmez.')
                ->action(function (Product $record) {
                    RewriteProductContent::dispatch([$record->id], config('services.anthropic.content_model'));
                    Notification::make()->success()->title('AI kuyruğuna alındı')->send();
                }),
        ];
    }

    /** @param  Product  $record */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        // Editör HTML'i yeniden biçimlendirir (<p></p>, boşluklar): metnin kendisi değiştiyse "elle yazıldı" say
        $text = fn ($html) => trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $html))));
        $contentChanged = trim((string) $record->title) !== trim((string) ($data['title'] ?? $record->title))
            || (array_key_exists('description', $data) && $text($record->description) !== $text($data['description']));

        $record->fill($data);
        if ($contentChanged) {
            $record->content_source = ContentSource::Manual; // elle düzenlenen metni import ezmez
        }

        if ($record->status === ProductStatus::Active && $record->isDirty('status')
            && ($blockers = app(ProductPublisher::class)->blockers($record)) !== []) {
            throw ValidationException::withMessages(['data.status' => 'Yayına alınamaz: '.implode(', ', $blockers).'.']);
        }

        $record->save();

        return $record;
    }
}
