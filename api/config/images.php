<?php

return [
    // Ürün görselleri. Şimdilik sunucu diski (public); R2'ye geçişte IMAGE_DISK=r2 + disk tanımı.
    'disk' => env('IMAGE_DISK', 'public'),

    'queue_connection' => env('IMAGE_QUEUE_CONNECTION', 'redis'),
    'queue' => 'images',

    'max_bytes' => 10 * 1024 * 1024,
    'max_pixels' => 40_000_000, // GD bellek koruması (~160 MB'a kadar)
    'timeout' => 20,

    'sizes' => [
        'main' => 1200,
        'thumb' => 400,
    ],
    'quality' => 82,

    // Tedarikçi URL'si iç ağa (localhost, 10.x, 169.254.x ...) gidemez (SSRF koruması)
    'block_private_hosts' => env('IMAGE_BLOCK_PRIVATE_HOSTS', true),
];
