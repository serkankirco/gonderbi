<?php

namespace App\Domain\Supply\Enums;

use Filament\Support\Contracts\HasLabel;

enum OrderChannel: string implements HasLabel
{
    case Email = 'email';
    case Panel = 'panel';
    case Api = 'api';

    public function getLabel(): string
    {
        return match ($this) {
            self::Email => 'E-posta',
            self::Panel => 'Tedarikçi paneli',
            self::Api => 'API',
        };
    }
}
