<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('claims', function (Blueprint $table) {
            $table->id();
            $table->foreignId('social_post_id')->constrained('social_posts')->cascadeOnDelete();
            $table->foreignId('social_post_version_id')->constrained('social_post_versions')->cascadeOnDelete();
            $table->foreignId('account_id')->constrained('social_accounts')->restrictOnDelete();
            $table->string('type', 30);
            $table->text('original_text');
            $table->text('normalized_text')->nullable();
            $table->string('subject')->nullable();
            $table->string('predicate')->nullable();
            $table->jsonb('expected_value')->nullable();
            $table->decimal('confidence', 5, 4);
            $table->string('status', 30);
            $table->string('extractor', 100);
            $table->string('extractor_version', 50);
            $table->jsonb('extraction_metadata')->nullable();
            $table->timestamps();

            $table->unique(
                ['social_post_version_id', 'extractor', 'extractor_version', 'original_text'],
                'claims_extraction_unique',
            );
            $table->index(['social_post_id', 'social_post_version_id']);
            $table->index(['account_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('claims');
    }
};
