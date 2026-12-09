<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('raw_social_post_payloads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('platform_id')->constrained('social_platforms')->cascadeOnDelete();
            $table->string('external_post_id');
            $table->jsonb('payload');
            $table->string('payload_hash', 64);
            $table->timestamp('received_at')->index();
            $table->string('collector_version')->nullable();
            $table->string('parser_version')->nullable();
            $table->timestamps();

            $table->unique(['platform_id', 'external_post_id', 'payload_hash'], 'raw_post_platform_external_hash_unique');
            $table->index(['platform_id', 'external_post_id']);
            $table->index('payload_hash');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('raw_social_post_payloads');
    }
};
