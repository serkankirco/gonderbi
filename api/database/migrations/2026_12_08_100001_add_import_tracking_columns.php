<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('supplier_offers', function (Blueprint $table) {
            // Tedarikçinin ana ürün kodu: varyantları aynı ürün altında toplamak için
            $table->string('parent_sku', 128)->nullable()->after('supplier_sku');
            // Tedarikçinin barkodu (GTIN olmayabilir, ör. "HS4047040576")
            $table->string('supplier_barcode', 64)->nullable()->after('parent_sku');
            // Deaktivasyon: full run sonunda bu run'da görülmeyenler kapanır
            $table->foreignId('last_import_run_id')->nullable()->after('last_seen_at')
                ->constrained('import_runs')->nullOnDelete();

            $table->index(['supplier_id', 'parent_sku']);
            $table->index(['supplier_id', 'is_active', 'last_import_run_id']);
        });

        Schema::table('products', function (Blueprint $table) {
            $table->jsonb('images')->default('[]')->after('attributes'); // kaynak URL'ler; görsel kuyruğu Sprint 3
        });

        Schema::table('import_runs', function (Blueprint $table) {
            $table->text('error_message')->nullable()->after('stats');
        });
    }

    public function down(): void
    {
        Schema::table('import_runs', fn (Blueprint $t) => $t->dropColumn('error_message'));
        Schema::table('products', fn (Blueprint $t) => $t->dropColumn('images'));
        Schema::table('supplier_offers', function (Blueprint $table) {
            $table->dropIndex(['supplier_id', 'is_active', 'last_import_run_id']);
            $table->dropIndex(['supplier_id', 'parent_sku']);
            $table->dropConstrainedForeignId('last_import_run_id');
            $table->dropColumn(['parent_sku', 'supplier_barcode']);
        });
    }
};
