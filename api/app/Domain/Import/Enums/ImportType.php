<?php

namespace App\Domain\Import\Enums;

use Filament\Support\Contracts\HasLabel;

enum ImportType: string implements HasLabel
{
    case Full = 'full';
    case Stock = 'stock';

    public function getLabel(): string
    {
        return match ($this) {
            self::Full => 'Tam',
            self::Stock => 'Stok/fiyat',
        };
    }
}
