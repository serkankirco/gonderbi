<?php

namespace App\Domain\Supply\Enums;

enum FeedFormat: string
{
    case Xml = 'xml';
    case Json = 'json';
    case Csv = 'csv';
    case Xlsx = 'xlsx';
}
