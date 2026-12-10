<?php

namespace App\Filament\Resources\Suppliers\Schemas;

use App\Domain\Supply\Enums\OrderChannel;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class SupplierForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Ad')
                    ->required()
                    ->maxLength(255),
                Select::make('order_channel')
                    ->label('Sipariş iletimi')
                    ->options(OrderChannel::class)
                    ->default(OrderChannel::Email)
                    ->required(),
                TextInput::make('sla_hours')
                    ->label('Kargoya verme süresi (saat)')
                    ->numeric()->minValue(1)->default(24)->required(),
                TextInput::make('payment_term_days')
                    ->label('Ödeme vadesi (gün)')
                    ->numeric()->minValue(0)->default(0),
                TextInput::make('min_stock_threshold')
                    ->label('Min. stok eşiği')
                    ->helperText('Bu stoğun altındaki teklifler satışa kapalı (hayalet stok koruması).')
                    ->numeric()->minValue(0)->default(2)->required(),
                Toggle::make('is_active')
                    ->label('Aktif')
                    ->default(true),
                Toggle::make('adopt_categories')
                    ->label('Feed kategorilerini aynen kullan')
                    ->helperText('Açıkken feed\'deki yeni kategoriler bizim kategori ağacına aynen açılır ve otomatik eşlenir.'),
                KeyValue::make('contact')
                    ->label('İletişim')
                    ->keyLabel('Alan')
                    ->valueLabel('Değer')
                    ->columnSpanFull(),
            ]);
    }
}
