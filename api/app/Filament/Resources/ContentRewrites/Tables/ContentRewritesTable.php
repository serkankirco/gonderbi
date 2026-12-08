<?php

namespace App\Filament\Resources\ContentRewrites\Tables;

use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Services\ContentRewriteService;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;

class ContentRewritesTable
{
    public const STATUSES = ['ready' => 'Onay bekliyor', 'applied' => 'Uygulandı', 'rejected' => 'Reddedildi', 'failed' => 'Hata'];

    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('id')
            ->description('AI taslağı onaylanana kadar ürünün mevcut metni değişmez. Onaylanan metni sonraki importlar ezmez.')
            ->columns([
                TextColumn::make('id')->label('#')->sortable(),
                TextColumn::make('title')->label('Mevcut başlık')->wrap()->searchable()
                    ->color('gray'),
                TextColumn::make('rewrite.title')->label('AI başlık')->wrap()->weight('medium')->placeholder('—'),
                TextColumn::make('rewrite.model')->label('Model')->badge()->color('gray')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('rewrite_status')->label('Durum')->badge()
                    ->formatStateUsing(fn ($state) => self::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => match ($state) {
                        'ready' => 'warning', 'applied' => 'success', 'failed' => 'danger', default => 'gray',
                    }),
            ])
            ->filters([
                SelectFilter::make('rewrite_status')->label('Durum')->options(self::STATUSES)->default('ready'),
            ])
            ->recordActions([
                Action::make('compare')
                    ->label('Karşılaştır')
                    ->icon(Heroicon::OutlinedEye)
                    ->modalWidth('6xl')
                    ->modalHeading(fn (Product $record) => "#{$record->id}")
                    ->schema(fn (Product $record) => [
                        Grid::make(2)->schema([
                            Section::make('Mevcut (tedarikçi)')->schema([
                                TextEntry::make('old_title')->label('Başlık')->state($record->title),
                                TextEntry::make('old_desc')->label('Açıklama')->state(new HtmlString(e(strip_tags((string) $record->description))))
                                    ->extraAttributes(['style' => 'max-height:28rem;overflow:auto;white-space:pre-line']),
                            ]),
                            Section::make('AI taslağı')->schema([
                                TextEntry::make('new_title')->label('Başlık')->state($record->rewrite['title'] ?? '—'),
                                TextEntry::make('new_desc')->label('Açıklama')->html()->state($record->rewrite['description'] ?? '—')
                                    ->extraAttributes(['class' => 'prose prose-sm max-w-none dark:prose-invert', 'style' => 'max-height:24rem;overflow:auto']),
                                TextEntry::make('seo')->label('SEO')->state(new HtmlString(
                                    '<strong>'.e($record->rewrite['seo_title'] ?? '').'</strong><br>'.e($record->rewrite['seo_description'] ?? '')
                                )),
                            ]),
                        ]),
                    ])
                    ->modalSubmitAction(fn (Action $action, Product $record) => $record->rewrite_status === 'ready' ? $action->label('Onayla') : false)
                    ->action(fn (Product $record) => self::approve(collect([$record]))),
                Action::make('approve')
                    ->label('Onayla')
                    ->icon(Heroicon::OutlinedCheck)
                    ->color('success')
                    ->visible(fn (Product $record) => $record->rewrite_status === 'ready')
                    ->action(fn (Product $record) => self::approve(collect([$record]))),
                Action::make('reject')
                    ->label('Reddet')
                    ->icon(Heroicon::OutlinedXMark)
                    ->color('danger')
                    ->visible(fn (Product $record) => $record->rewrite_status === 'ready')
                    ->action(fn (Product $record) => app(ContentRewriteService::class)->reject($record)),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('approve_selected')
                        ->label('Seçilenleri onayla')
                        ->icon(Heroicon::OutlinedCheck)
                        ->requiresConfirmation()
                        ->action(fn (Collection $records) => self::approve($records))
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('reject_selected')
                        ->label('Seçilenleri reddet')
                        ->icon(Heroicon::OutlinedXMark)
                        ->color('danger')
                        ->requiresConfirmation()
                        ->action(fn (Collection $records) => $records->each(fn ($p) => app(ContentRewriteService::class)->reject($p)))
                        ->deselectRecordsAfterCompletion(),
                ]),
            ]);
    }

    private static function approve(Collection $records): void
    {
        $svc = app(ContentRewriteService::class);
        $n = $records->filter(fn (Product $p) => $svc->apply($p))->count();
        Notification::make()->success()->title("{$n} ürünün metni güncellendi")->send();
    }
}
