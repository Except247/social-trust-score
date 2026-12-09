<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('social_posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('platform_id')->constrained('social_platforms')->cascadeOnDelete();
            $table->string('external_id');
            $table->foreignId('account_id')->constrained('social_accounts')->restrictOnDelete();
            $table->unsignedBigInteger('current_version_id')->nullable();
            $table->string('canonical_url')->nullable();
            $table->string('language', 20)->nullable();
            $table->timestamp('published_at')->nullable();
            $table->foreignId('reply_to_post_id')->nullable()->constrained('social_posts')->nullOnDelete();
            $table->foreignId('quoted_post_id')->nullable()->constrained('social_posts')->nullOnDelete();
            $table->foreignId('reposted_post_id')->nullable()->constrained('social_posts')->nullOnDelete();
            $table->string('availability_status', 50)->default('active')->index();
            $table->timestamp('first_seen_at');
            $table->timestamp('last_seen_at');
            $table->timestamp('deleted_at_platform')->nullable();
            $table->timestamps();

            $table->unique(['platform_id', 'external_id']);
            $table->index(['account_id', 'published_at']);
            $table->index(['platform_id', 'published_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('social_posts');
    }
};
