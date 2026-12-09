<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chunk_embeddings', function (Blueprint $table) {
            $table->id();

            $table->foreignId('chunk_id')
                ->constrained('document_chunks')
                ->cascadeOnDelete();

            $table->string('provider', 50)->default('openai');
            $table->string('model', 100);
            $table->unsignedInteger('dimensions')->default(1536);

            // Нужен для проверки, актуален ли embedding для текущего текста chunk
            $table->string('content_hash', 64);

            // Один chunk может иметь несколько embeddings, но только один active
            $table->boolean('is_active')->default(true);

            $table->timestamp('generated_at')->nullable();

            $table->timestamps();

            $table->index('chunk_id');
            $table->index('is_active');
            $table->index(['chunk_id', 'is_active']);
            $table->index('provider');
            $table->index('model');
        });

        DB::statement('ALTER TABLE chunk_embeddings ADD COLUMN embedding vector(1536)');

        // Индекс для similarity search
        // Для cosine distance обычно используют vector_cosine_ops
        DB::statement('CREATE INDEX chunk_embeddings_embedding_ivfflat_idx ON chunk_embeddings USING ivfflat (embedding vector_cosine_ops)');

        // Можно также ограничить один активный embedding на chunk:
        DB::statement('CREATE UNIQUE INDEX chunk_embeddings_one_active_per_chunk_idx ON chunk_embeddings (chunk_id) WHERE is_active = true');
    }

    public function down(): void
    {
        Schema::dropIfExists('chunk_embeddings');
    }
};
