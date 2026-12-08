<?php

namespace App\Filament\Resources\ImportRuns\Schemas;

use App\Domain\Import\Models\ImportRun;
use Filament\Infolists\Components\KeyValueEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ImportRunInfolist
{
    /** Sayaç anahtarlarının Türkçe karşılıkları */
    public const STAT_LABELS = [
        'items' => 'Feed\'deki ürün',
        'processed' => 'İşlenen',
        'errors' => 'Hatalı',
        'created' => 'Yeni teklif',
        'updated' => 'Güncellenen teklif',
        'skipped' => 'Atlanan (stok senk.)',
        'deactivated' => 'Kapatılan teklif',
        'products_created' => 'Yeni ürün (taslak)',
        'variants_created' => 'Yeni varyant',
        'pending_category' => 'Kategori eşleşmesi bekleyen',
        'price_jumps' => 'Fiyat sıçraması',
        'prices_changed' => 'Fiyatı değişen varyant',
        'active_before' => 'Önceki aktif teklif',
        'active_after' => 'Sonraki aktif teklif',
        'kill_switch' => 'Kill switch',
        'chunks' => 'Parça',
        'failed_chunks' => 'Hatalı parça',
        'bytes' => 'Boyut (bayt)',
        'not_modified' => 'Değişmemiş (304)',
        'images_queued' => 'İndirme kuyruğuna giren görsel',
    ];

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->columns(4)
                    ->schema([
                        TextEntry::make('feed.supplier.name')->label('Tedarikçi'),
                        TextEntry::make('type')->label('Tür')->badge(),
                        TextEntry::make('status')->label('Durum')->badge(),
                        TextEntry::make('duration')
                            ->label('Süre')
                            ->state(fn (ImportRun $r) => $r->started_at && $r->finished_at
                                ? $r->started_at->diffForHumans($r->finished_at, true)
                                : '—'),
                        TextEntry::make('started_at')->label('Başladı')->dateTime('d.m.Y H:i:s')->placeholder('—'),
                        TextEntry::make('finished_at')->label('Bitti')->dateTime('d.m.Y H:i:s')->placeholder('—'),
                        TextEntry::make('archive_path')->label('Arşiv')->placeholder('—')->copyable()->columnSpan(2),
                        TextEntry::make('error_message')
                            ->label('Not / hata')
                            ->color('danger')
                            ->visible(fn (ImportRun $r) => filled($r->error_message))
                            ->columnSpanFull(),
                    ]),
                Section::make('Sayaçlar')
                    ->schema([
                        KeyValueEntry::make('stats')
                            ->hiddenLabel()
                            ->keyLabel('Sayaç')
                            ->valueLabel('Değer')
                            ->state(fn (ImportRun $r) => collect($r->stats ?? [])
                                ->mapWithKeys(fn ($v, $k) => [self::STAT_LABELS[$k] ?? $k => is_numeric($v) ? number_format((float) $v, 0, ',', '.') : (string) $v])
                                ->all()),
                    ]),
            ]);
    }
}
