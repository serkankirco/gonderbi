<?php

namespace Database\Seeders;

use App\Domain\Supply\Models\Supplier;
use Illuminate\Database\Seeder;

/**
 * Sahte tedarikçi + feed. Feed dosyası: tests/Fixtures/feeds/demo-supplier.xml
 */
class DemoSupplierSeeder extends Seeder
{
    public function run(): void
    {
        $supplier = Supplier::firstOrCreate(['name' => 'Demo Tedarik A.Ş.'], [
            'contact' => ['email' => 'siparis@demo-tedarik.test', 'person' => 'Ayşe Yılmaz'],
            'order_channel' => 'email',
            'payment_term_days' => 15,
            'sla_hours' => 24,
        ]);

        $supplier->feeds()->firstOrCreate(['url' => 'file://'.base_path('tests/Fixtures/feeds/demo-supplier.xml')], [
            'format' => 'xml',
            'encoding' => 'UTF-8',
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
                'transforms' => ['cost_price' => ['decimal_tr'], 'vat_included' => true],
            ],
        ]);
    }
}
