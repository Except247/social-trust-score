<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('social_post_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('social_post_id')->constrained('social_posts')->cascadeOnDelete();
            $table->foreignId('raw_payload_id')->nullable()->constrained('raw_social_post_payloads')->nullOnDelete();
            $table->unsignedInteger('version_number');
            $table->longText('text');
            $table->string('content_hash', 64);
            $table->jsonb('normalized_data')->nullable();
            $table->timestamp('observed_at');
            $table->boolean('is_current')->default(true);
            $table->timestamps();

            $table->unique(['social_post_id', 'version_number']);
            $table->unique(['social_post_id', 'content_hash']);
            $table->index(['social_post_id', 'is_current']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('social_post_versions');
    }
};
