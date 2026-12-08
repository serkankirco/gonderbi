<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PostgreSQL foreign key'lere otomatik index açmaz. Import'ta ürün başına
 * sorgulanan kolonlar seq scan'e düşüyordu (13k üründe dakikalar).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_variants', fn (Blueprint $t) => $t->index('product_id'));
        Schema::table('products', function (Blueprint $t) {
            $t->index('brand_id');
            $t->index('category_id');
        });
        Schema::table('categories', fn (Blueprint $t) => $t->index('parent_id'));
        Schema::table('category_maps', fn (Blueprint $t) => $t->index('category_id'));
        Schema::table('import_errors', fn (Blueprint $t) => $t->index('import_run_id'));
        Schema::table('supplier_feeds', fn (Blueprint $t) => $t->index('supplier_id'));
    }

    public function down(): void
    {
        Schema::table('supplier_feeds', fn (Blueprint $t) => $t->dropIndex(['supplier_id']));
        Schema::table('import_errors', fn (Blueprint $t) => $t->dropIndex(['import_run_id']));
        Schema::table('category_maps', fn (Blueprint $t) => $t->dropIndex(['category_id']));
        Schema::table('categories', fn (Blueprint $t) => $t->dropIndex(['parent_id']));
        Schema::table('products', function (Blueprint $t) {
            $t->dropIndex(['brand_id']);
            $t->dropIndex(['category_id']);
        });
        Schema::table('product_variants', fn (Blueprint $t) => $t->dropIndex(['product_id']));
    }
};
