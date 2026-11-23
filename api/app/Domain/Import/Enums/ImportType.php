<?php

namespace App\Domain\Import\Enums;

enum ImportType: string
{
    case Full = 'full';
    case Stock = 'stock';
}
