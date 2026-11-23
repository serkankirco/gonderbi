<?php

namespace App\Domain\Catalog\Enums;

enum ContentSource: string
{
    case Supplier = 'supplier';
    case Ai = 'ai';
    case Manual = 'manual';
}
