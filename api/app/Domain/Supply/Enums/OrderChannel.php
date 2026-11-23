<?php

namespace App\Domain\Supply\Enums;

enum OrderChannel: string
{
    case Email = 'email';
    case Panel = 'panel';
    case Api = 'api';
}
