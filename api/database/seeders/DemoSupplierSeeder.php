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
            'mapping' => config('feed_presets.generic_tr.mapping'),
        ]);
    }
}
