<?php

namespace App\Filament\Resources\ImportRuns\Tables;

use App\Domain\Import\Enums\ImportStatus;
use App\Domain\Import\Enums\ImportType;
use App\Domain\Import\Models\ImportRun;
use App\Domain\Supply\Models\Supplier;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ImportRunsTable
{
    public static function configure(Table $table): Table
    {
        $stat = fn (string $key) => fn (ImportRun $r) => number_format((int) ($r->stats[$key] ?? 0), 0, ',', '.');

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('feed.supplier'))
            ->defaultSort('id', 'desc')
            ->poll('10s')
            ->columns([
                TextColumn::make('id')->label('#')->sortable(),
                TextColumn::make('feed.supplier.name')->label('Tedarikçi'),
                TextColumn::make('type')->label('Tür')->badge()->color('gray'),
                TextColumn::make('status')->label('Durum')->badge(),
                TextColumn::make('items')->label('Ürün')->state($stat('items'))->alignEnd(),
                TextColumn::make('created')->label('Yeni')->state($stat('created'))->alignEnd(),
                TextColumn::make('updated')->label('Güncel')->state($stat('updated'))->alignEnd(),
                TextColumn::make('deactivated')->label('Kapanan')->state($stat('deactivated'))->alignEnd(),
                TextColumn::make('errors')->label('Hata')->state($stat('errors'))->alignEnd()
                    ->color(fn (ImportRun $r) => ($r->stats['errors'] ?? 0) > 0 ? 'danger' : null),
                TextColumn::make('started_at')->label('Başladı')->dateTime('d.m H:i')->sortable()->placeholder('—'),
                TextColumn::make('duration')->label('Süre')
                    ->state(fn (ImportRun $r) => $r->started_at && $r->finished_at
                        ? $r->started_at->diffForHumans($r->finished_at, true, true)
                        : '—'),
            ])
            ->filters([
                SelectFilter::make('status')->label('Durum')->options(ImportStatus::class),
                SelectFilter::make('type')->label('Tür')->options(ImportType::class),
                SelectFilter::make('supplier')
                    ->label('Tedarikçi')
                    ->options(fn () => Supplier::orderBy('name')->pluck('name', 'id'))
                    ->query(fn (Builder $query, array $data) => $data['value']
                        ? $query->whereHas('feed', fn ($f) => $f->where('supplier_id', $data['value']))
                        : $query),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }
}
