<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('social_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('platform_id')->constrained('social_platforms')->cascadeOnDelete();
            $table->string('external_id');
            $table->string('handle')->nullable();
            $table->string('display_name')->nullable();
            $table->string('profile_url')->nullable();
            $table->boolean('is_official')->default(false)->index();
            $table->jsonb('metadata')->nullable();
            $table->timestamp('first_seen_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();

            $table->unique(['platform_id', 'external_id']);
            $table->index(['platform_id', 'handle']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('social_accounts');
    }
};
