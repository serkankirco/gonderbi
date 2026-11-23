<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->jsonb('contact')->default('{}'); // {email, phone, person}
            $table->string('order_channel', 16)->default('email'); // email|panel|api
            $table->unsignedSmallInteger('payment_term_days')->default(0);
            $table->unsignedSmallInteger('sla_hours')->default(24);
            $table->unsignedSmallInteger('min_stock_threshold')->default(2); // hayalet stok koruması
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('supplier_feeds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_id')->constrained()->cascadeOnDelete();
            $table->string('url', 2048);
            $table->string('format', 8)->default('xml'); // xml|json|csv|xlsx
            $table->string('encoding', 32)->default('UTF-8');
            $table->jsonb('mapping')->default('{}');
            $table->string('full_sync_cron')->default('0 3 * * *');
            $table->string('stock_sync_cron')->default('*/30 * * * *');
            $table->string('etag')->nullable();
            $table->string('last_modified')->nullable();
            $table->timestamp('last_run_at')->nullable();
            $table->timestamp('last_success_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('supplier_offers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_id')->constrained()->cascadeOnDelete();
            $table->foreignId('variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $table->string('supplier_sku', 128);
            $table->decimal('cost_price', 12, 2);
            $table->char('currency', 3)->default('TRY');
            $table->decimal('vat_rate', 5, 2)->default(20);
            $table->integer('stock')->default(0);
            $table->timestamp('last_seen_at')->nullable()->index();
            $table->boolean('is_active')->default(true);
            $table->string('review_reason', 32)->nullable(); // price_jump vb. → yayından alındı
            $table->timestamps();

            $table->unique(['supplier_id', 'supplier_sku']);
            $table->index(['variant_id', 'is_active']);
        });

        Schema::create('category_maps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_id')->constrained()->cascadeOnDelete();
            $table->string('source_path', 1024);
            $table->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();

            $table->unique(['supplier_id', 'source_path']);
        });

        Schema::create('attribute_maps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_id')->constrained()->cascadeOnDelete();
            $table->string('source_key');
            $table->string('source_value')->nullable();
            $table->string('target_key');
            $table->string('target_value')->nullable();
            $table->timestamps();

            $table->index(['supplier_id', 'source_key']);
        });

        Schema::create('price_rules', function (Blueprint $table) {
            $table->id();
            $table->string('scope', 16); // global|category|brand|supplier
            $table->unsignedBigInteger('scope_id')->nullable();
            $table->decimal('margin_percent', 5, 2);
            $table->decimal('min_margin_amount', 12, 2)->default(60);
            $table->string('rounding', 8)->default('x.90'); // x.90|x.99|none
            $table->integer('priority')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['scope', 'scope_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('price_rules');
        Schema::dropIfExists('attribute_maps');
        Schema::dropIfExists('category_maps');
        Schema::dropIfExists('supplier_offers');
        Schema::dropIfExists('supplier_feeds');
        Schema::dropIfExists('suppliers');
    }
};
