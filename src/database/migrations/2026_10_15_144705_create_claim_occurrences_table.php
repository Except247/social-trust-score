<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('claim_occurrences', function (Blueprint $table) {
            $table->id();

            $table->foreignId('claim_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->foreignId('social_post_version_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->text('original_text');

            $table->timestamps();

            $table->unique([
                'claim_id',
                'social_post_version_id',
            ]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('claim_occurrences');
    }
};
