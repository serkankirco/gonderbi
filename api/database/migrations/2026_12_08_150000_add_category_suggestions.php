<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('category_maps', function (Blueprint $table) {
            // AI önerisi: ya mevcut kategori ya da açılacak yeni yol ("Ana > Alt > Yaprak")
            $table->foreignId('suggested_category_id')->nullable()->after('category_id')->constrained('categories')->nullOnDelete();
            $table->string('suggested_path', 512)->nullable()->after('suggested_category_id');
            $table->decimal('suggestion_confidence', 3, 2)->nullable()->after('suggested_path');
            $table->string('suggestion_reason', 500)->nullable()->after('suggestion_confidence');
            $table->timestamp('suggested_at')->nullable()->after('suggestion_reason');
        });

        // Teklif hangi tedarikçi kategorisinden geldi → onayda ürünlere anında uygulanır
        Schema::table('supplier_offers', function (Blueprint $table) {
            $table->foreignId('category_map_id')->nullable()->after('variant_id')->constrained('category_maps')->nullOnDelete();
            $table->index('category_map_id');
        });
    }

    public function down(): void
    {
        Schema::table('supplier_offers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('category_map_id');
        });
        Schema::table('category_maps', function (Blueprint $table) {
            $table->dropConstrainedForeignId('suggested_category_id');
            $table->dropColumn(['suggested_path', 'suggestion_confidence', 'suggestion_reason', 'suggested_at']);
        });
    }
};
