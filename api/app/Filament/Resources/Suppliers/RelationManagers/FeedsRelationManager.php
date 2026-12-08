<?php

namespace App\Filament\Resources\Suppliers\RelationManagers;

use App\Domain\Import\Enums\ImportType;
use App\Domain\Import\Services\ImportRunner;
use App\Domain\Supply\Enums\FeedFormat;
use App\Domain\Supply\Models\SupplierFeed;
use Cron\CronExpression;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;

class FeedsRelationManager extends RelationManager
{
    protected static string $relationship = 'feeds';

    protected static ?string $title = 'Feed\'ler';

    protected static ?string $modelLabel = 'Feed';

    public function form(Schema $schema): Schema
    {
        $presets = collect(config('feed_presets'))->mapWithKeys(fn ($p, $k) => [$k => $p['label'] ?? $k]);

        return $schema
            ->components([
                TextInput::make('url')
                    ->label('Feed adresi')
                    ->helperText('Tedarikçinin verdiği XML linki. Token içerir, kimseyle paylaşma.')
                    ->required()
                    ->maxLength(2048)
                    ->password()
                    ->revealable()
                    ->rule(fn () => function (string $attr, $value, $fail) {
                        $scheme = strtolower((string) parse_url((string) $value, PHP_URL_SCHEME));
                        $allowed = config('import.allow_file_urls') ? ['http', 'https', 'file'] : ['http', 'https'];
                        if (! in_array($scheme, $allowed, true)) {
                            $fail('Adres http(s):// ile başlamalı.');
                        }
                    })
                    ->columnSpanFull(),
                Select::make('preset')
                    ->label('Hazır eşleme')
                    ->helperText('Seçince aşağıdaki eşleme JSON\'u doldurulur.')
                    ->options($presets)
                    ->dehydrated(false)
                    ->live()
                    ->afterStateUpdated(function (Set $set, ?string $state) {
                        if ($state && $mapping = config("feed_presets.{$state}.mapping")) {
                            $set('mapping', json_encode($mapping, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                        }
                    }),
                Select::make('format')
                    ->label('Format')
                    ->options(collect(FeedFormat::cases())->mapWithKeys(fn ($c) => [$c->value => strtoupper($c->value)]))
                    ->default(FeedFormat::Xml->value)
                    ->disableOptionWhen(fn (string $value) => $value !== FeedFormat::Xml->value)
                    ->required(),
                TextInput::make('full_sync_cron')
                    ->label('Tam senkron (cron)')
                    ->helperText('İstanbul saati. Varsayılan her gece 03:00.')
                    ->default('0 3 * * *')
                    ->rule(fn () => self::cronRule()),
                TextInput::make('stock_sync_cron')
                    ->label('Stok/fiyat senkronu (cron)')
                    ->helperText('Varsayılan 30 dakikada bir.')
                    ->default('*/30 * * * *')
                    ->rule(fn () => self::cronRule()),
                Toggle::make('is_active')
                    ->label('Aktif (zamanlanmış çalışsın)')
                    ->default(true),
                Textarea::make('mapping')
                    ->label('Eşleme (JSON)')
                    ->rows(18)
                    ->required()
                    ->extraInputAttributes(['class' => 'font-mono text-xs'])
                    ->formatStateUsing(fn ($state) => is_array($state)
                        ? json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                        : $state)
                    ->dehydrateStateUsing(fn ($state) => is_string($state) ? json_decode($state, true) : $state)
                    ->rule(fn () => function (string $attr, $value, $fail) {
                        $data = is_string($value) ? json_decode($value, true) : $value;
                        if (! is_array($data)) {
                            $fail('Geçerli JSON değil.');
                        } elseif (empty($data['fields']['supplier_sku']) || empty($data['fields']['title'])) {
                            $fail('fields.supplier_sku ve fields.title zorunlu.');
                        }
                    })
                    ->columnSpanFull(),
            ]);
    }

    private static function cronRule(): \Closure
    {
        return function (string $attr, $value, $fail) {
            if ($value !== null && $value !== '' && ! CronExpression::isValidExpression($value)) {
                $fail('Geçersiz cron ifadesi.');
            }
        };
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitle(fn (SupplierFeed $r) => parse_url($r->url, PHP_URL_HOST) ?: "Feed #{$r->id}")
            ->columns([
                TextColumn::make('url')
                    ->label('Adres')
                    // Token'ı listede gösterme
                    ->formatStateUsing(fn (string $state) => (parse_url($state, PHP_URL_HOST) ?: Str::before($state, ':')).'/…'),
                TextColumn::make('full_sync_cron')->label('Tam')->fontFamily('mono'),
                TextColumn::make('stock_sync_cron')->label('Stok')->fontFamily('mono'),
                TextColumn::make('last_success_at')->label('Son başarılı')->since()->placeholder('—'),
                TextColumn::make('last_run_at')->label('Son çalışma')->since()->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
                ToggleColumn::make('is_active')->label('Aktif'),
            ])
            ->headerActions([
                CreateAction::make(),
            ])
            ->recordActions([
                ActionGroup::make([
                    self::runAction(ImportType::Full),
                    self::runAction(ImportType::Stock),
                ])->label('Çalıştır')->icon(Heroicon::OutlinedPlay)->button(),
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    private static function runAction(ImportType $type): Action
    {
        return Action::make("run_{$type->value}")
            ->label($type === ImportType::Full ? 'Tam senkron başlat' : 'Stok/fiyat senkronu başlat')
            ->icon($type === ImportType::Full ? Heroicon::OutlinedArrowPath : Heroicon::OutlinedCurrencyDollar)
            ->requiresConfirmation()
            ->modalDescription($type === ImportType::Full
                ? 'Feed indirilir, yeni ürünler taslak açılır, feed\'de olmayan teklifler kapatılır (kill switch korur).'
                : 'Sadece mevcut tekliflerin stok ve fiyatı güncellenir.')
            ->action(function (SupplierFeed $record) use ($type) {
                $run = app(ImportRunner::class)->start($record, $type);

                $run
                    ? Notification::make()->success()->title("Kuyruğa alındı (run #{$run->id})")->body('İçe Aktarım → Geçmiş ekranından takip et.')->send()
                    : Notification::make()->warning()->title('Bu feed için zaten çalışan bir aktarım var.')->send();
            });
    }
}
