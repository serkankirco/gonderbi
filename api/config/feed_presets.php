<?php

/*
 * Hazır feed mapping'leri. Panelde feed oluştururken seçilir, sonra elle düzenlenebilir.
 * Sözdizimi: App\Domain\Import\Mapping\MappingAdapter
 */
return [
    // netafast.com.tr altyapılı bayi feed'leri (ör. Hepsibayi / hepsicdn.com.tr)
    'netafast' => [
        'label' => 'Netafast (Hepsibayi vb.)',
        'mapping' => [
            'item_path' => '/products/product',
            'fields' => [
                'supplier_sku' => 'stock_code',
                'gtin' => 'barcode',
                'title' => 'title',
                'description' => 'description',
                'brand' => 'brand',
                'category_path' => 'category',
                'cost_price' => 'sale_price',
                'currency' => 'currency',
                'vat_rate' => 'tax',
                'stock' => 'stock',
                'images' => 'image_*',
            ],
            'attributes' => [
                'desi' => 'desi',
            ],
            'variants' => [
                'path' => 'variants/variant',
                'gtin' => 'barcode',
                'stock' => 'stock',
                'price' => 'price',
                // İkinci boyut: <color> (ör. Beden=S + color=Kırmızı). Ad/değer çifti aynı anahtarı ezerse değer zaten aynı.
                'options' => ['renk' => 'color'],
                'option_pairs' => ['name' => 'name', 'value' => 'value'],
            ],
            'transforms' => [
                'title' => [['strip_regex' => '/\s*-\(\d+\)\s*$/u'], 'trim'],
                'description' => ['html_decode'],
                'cost_price' => ['decimal'],
                'category_separator' => '>>>',
                'currency_map' => ['TL' => 'TRY', 'TRL' => 'TRY'],
                'ignore_brands' => ['Hepsibayi'],
                // sale_price = KDV dahil bayi alış fiyatı (Hepsibayi dokümanı, teyitli)
                'vat_included' => true,
            ],
        ],
    ],

    // CLAUDE.md §5.2 örneği (Türkçe etiketli klasik bayi XML'i)
    'generic_tr' => [
        'label' => 'Genel (Urunler/Urun)',
        'mapping' => [
            'item_path' => '/Urunler/Urun',
            'fields' => [
                'supplier_sku' => 'StokKodu',
                'gtin' => 'Barkod',
                'title' => 'UrunAdi',
                'description' => 'Aciklama',
                'brand' => 'Marka',
                'category_path' => 'Kategori',
                'cost_price' => 'AlisFiyati',
                'currency' => 'ParaBirimi',
                'vat_rate' => 'KDV',
                'stock' => 'Stok',
                'model_code' => 'ModelKodu',
                'images' => 'Resimler/Resim[]',
            ],
            'variants' => [
                'path' => 'Varyantlar/Varyant',
                'options' => ['beden' => 'Beden', 'renk' => 'Renk'],
                'sku' => 'VaryantKodu',
                'gtin' => 'VaryantBarkod',
                'stock' => 'VaryantStok',
            ],
            'transforms' => [
                'cost_price' => ['decimal_tr'],
                'description' => ['html_decode'],
                'category_separator' => '>',
                'vat_included' => true,
            ],
        ],
    ],
];
