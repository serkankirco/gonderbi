<?php

namespace App\Domain\Catalog\Enums;

enum ProductStatus: string
{
    case Draft = 'draft';
    case Active = 'active';
    case Passive = 'passive';

    public function label(): string
    {
        return __("catalog.status.{$this->value}");
    }
}
