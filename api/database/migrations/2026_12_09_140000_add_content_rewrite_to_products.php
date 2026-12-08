<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            // AI taslağı: {title, description, seo_title, seo_description, model, generated_at}. Onaylanınca ürüne yazılır.
            $table->jsonb('rewrite')->nullable()->after('content_source');
            $table->string('rewrite_status', 16)->nullable()->after('rewrite'); // ready|applied|rejected|failed
            $table->index('rewrite_status');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex(['rewrite_status']);
            $table->dropColumn(['rewrite', 'rewrite_status']);
        });
    }
};
