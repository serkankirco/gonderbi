<?php

namespace App\Domain\Import\Download;

final readonly class DownloadResult
{
    public function __construct(
        public bool $notModified,
        public ?string $localPath = null,     // işlenecek geçici dosya (iş bitince silinir)
        public ?string $archivePath = null,   // arşiv diskindeki .xml.gz
        public ?string $etag = null,
        public ?string $lastModified = null,
        public int $bytes = 0,
    ) {}
}
