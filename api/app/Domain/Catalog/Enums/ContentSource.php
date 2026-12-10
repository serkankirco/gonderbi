<?php

namespace App\Domain\Catalog\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum ContentSource: string implements HasColor, HasLabel
{
    case Supplier = 'supplier';
    case Ai = 'ai';
    case Manual = 'manual';

    public function getLabel(): string
    {
        return __("catalog.content_source.{$this->value}");
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Supplier => 'warning',
            self::Ai => 'info',
            self::Manual => 'success',
        };
    }
}
