<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_feed_id')->constrained()->cascadeOnDelete();
            $table->string('type', 8); // full|stock
            $table->string('status', 16)->default('pending'); // pending|running|completed|failed|needs_review
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->jsonb('stats')->default('{}'); // created, updated, deactivated, errors, skipped
            $table->string('archive_path')->nullable();
            $table->timestamps();

            $table->index(['supplier_feed_id', 'type', 'status']);
        });

        Schema::create('import_errors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_run_id')->constrained()->cascadeOnDelete();
            $table->string('supplier_sku', 128)->nullable();
            $table->string('code', 64);
            $table->text('message');
            $table->jsonb('payload')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_errors');
        Schema::dropIfExists('import_runs');
    }
};
