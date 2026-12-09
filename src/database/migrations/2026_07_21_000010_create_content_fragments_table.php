<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_fragments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('social_post_id')->constrained('social_posts')->cascadeOnDelete();
            $table->foreignId('social_post_version_id')->constrained('social_post_versions')->cascadeOnDelete();
            $table->foreignId('media_asset_id')->nullable()->constrained('media_assets')->nullOnDelete();
            $table->string('type', 50);
            $table->text('content')->nullable();
            $table->string('language', 20)->nullable();
            $table->unsignedInteger('position');
            $table->string('content_hash', 64);
            $table->string('extractor', 100);
            $table->string('extractor_version', 50);
            $table->jsonb('extraction_metadata')->nullable();
            $table->timestamps();

            $table->unique(
                ['social_post_version_id', 'extractor', 'extractor_version', 'content_hash'],
                'content_fragments_extraction_unique',
            );
            $table->index(['social_post_id', 'social_post_version_id']);
            $table->index(['social_post_version_id', 'position']);
            $table->index(['media_asset_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_fragments');
    }
};
