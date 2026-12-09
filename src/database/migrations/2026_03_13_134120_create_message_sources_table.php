<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('message_sources', function (Blueprint $table) {
            $table->id();

            $table->foreignId('message_id')
                ->constrained('conversation_messages')
                ->cascadeOnDelete();

            $table->foreignId('chunk_id')
                ->constrained('document_chunks')
                ->cascadeOnDelete();

            // Позиция источника в retrieval выдаче
            $table->unsignedInteger('rank')->nullable();

            // Distance / similarity score
            // numeric удобнее, чем float, для хранения расчётных значений
            $table->decimal('relevance_score', 10, 6)->nullable();

            $table->timestamps();

            $table->index('message_id');
            $table->index('chunk_id');
            $table->index(['message_id', 'rank']);
            $table->unique(['message_id', 'chunk_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('message_sources');
    }
};
