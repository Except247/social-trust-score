<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('social_post_media', function (Blueprint $table) {
            $table->id();
            $table->foreignId('social_post_id')->constrained('social_posts')->cascadeOnDelete();
            $table->foreignId('media_asset_id')->constrained('media_assets')->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->jsonb('metadata')->nullable();
            $table->timestamps();

            $table->unique(['social_post_id', 'media_asset_id']);
            $table->unique(['social_post_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('social_post_media');
    }
};
