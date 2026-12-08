<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->text('source_url');
            $table->char('source_hash', 40); // sha1(source_url): unique index için
            $table->unsignedSmallInteger('position')->default(0);
            $table->string('status', 16)->default('pending'); // pending|done|failed
            $table->char('checksum', 64)->nullable(); // sha256(içerik): aynı görsel bir kez saklanır
            $table->string('path')->nullable(); // ana WebP; küçük boy {checksum}_thumb.webp
            $table->unsignedSmallInteger('width')->nullable();
            $table->unsignedSmallInteger('height')->nullable();
            $table->unsignedInteger('bytes')->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->string('error', 255)->nullable();
            $table->timestamps();

            $table->unique(['product_id', 'source_hash']);
            $table->index('checksum');
            $table->index(['status', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_images');
    }
};
