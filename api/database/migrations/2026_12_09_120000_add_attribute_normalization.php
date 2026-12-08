<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Tedarikçinin ham varyant seçenekleri; eşleme değişince varyantlar bundan yeniden hesaplanır
        Schema::table('supplier_offers', function (Blueprint $table) {
            $table->jsonb('source_options')->nullable()->after('supplier_barcode');
        });

        // Mevcut teklifler: şimdiye kadar varyanta ham değer yazılıyordu
        DB::statement('UPDATE supplier_offers so SET source_options = pv.options
            FROM product_variants pv WHERE pv.id = so.variant_id AND so.source_options IS NULL');

        Schema::table('attribute_maps', function (Blueprint $table) {
            $table->unique(['supplier_id', 'source_key', 'source_value']);
        });
    }

    public function down(): void
    {
        Schema::table('attribute_maps', function (Blueprint $table) {
            $table->dropUnique(['supplier_id', 'source_key', 'source_value']);
        });
        Schema::table('supplier_offers', function (Blueprint $table) {
            $table->dropColumn('source_options');
        });
    }
};
