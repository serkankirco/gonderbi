<?php

return [
    // Import job'larının kuyruğu. Testte sync.
    'queue_connection' => env('IMPORT_QUEUE_CONNECTION', 'redis-imports'),
    'queue' => 'imports',

    'chunk_size' => (int) env('IMPORT_CHUNK_SIZE', 500),

    // Ham feed arşivi (gzip). Prod'da R2'ye geçince 'r2'.
    'archive_disk' => env('FEEDS_DISK', 'feeds'),
    'archive_retention_days' => (int) env('FEEDS_RETENTION_DAYS', 3),

    'http_timeout' => 300,

    // CLAUDE.md §5.4
    'kill_switch_drop_ratio' => 0.30,  // aktif teklif %30'dan fazla düşerse deaktivasyon yok
    'price_jump_ratio' => 0.50,        // maliyet %50'den fazla değişirse incelemeye

    // file:// yalnızca local/test (prod'da yerel dosya okuma açığı olmasın)
    'allow_file_urls' => env('APP_ENV') !== 'production',
];
