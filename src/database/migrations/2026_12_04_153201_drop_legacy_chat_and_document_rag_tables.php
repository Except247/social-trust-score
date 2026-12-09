<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $tables = [
            'message_sources',
            'conversation_messages',
            'conversations',
            'chunk_embeddings',
            'document_chunks',
            'documents',
        ];

        // Laravel runs PostgreSQL schema migrations in a transaction.
        DB::statement('LOCK TABLE '.implode(', ', $tables).' IN ACCESS EXCLUSIVE MODE');

        foreach ($tables as $table) {
            if (DB::table($table)->exists()) {
                throw new RuntimeException("Legacy table {$table} must be empty before removal.");
            }

            Schema::drop($table);
        }
    }

    public function down(): void
    {
        Schema::create('documents', function (Blueprint $table) {
            $table->id();

            $table->string('title');
            $table->string('original_name');
            $table->string('file_path');
            $table->string('mime_type')->nullable();
            $table->string('extension', 20)->nullable();

            // upload | url | manual
            $table->string('source_type', 50)->default('upload');

            // uploaded | parsing | parsed | chunked | ready_for_review | review_in_progress
            // approved_partially | approved_fully | indexing | indexed | failed
            $table->string('status', 50)->default('uploaded');

            $table->foreignId('uploaded_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->text('parse_error')->nullable();

            $table->timestamp('uploaded_at')->nullable();
            $table->timestamp('parsed_at')->nullable();
            $table->timestamp('review_ready_at')->nullable();
            $table->timestamp('indexed_at')->nullable();

            $table->timestamps();

            $table->index('status');
            $table->index('source_type');
            $table->index('uploaded_by');
        });

        Schema::create('document_chunks', function (Blueprint $table) {
            $table->id();

            $table->foreignId('document_id')
                ->constrained('documents')
                ->cascadeOnDelete();

            $table->unsignedInteger('chunk_index');
            $table->string('heading')->nullable();
            $table->longText('content');

            // SHA-256 или другой hash текста chunk
            $table->string('content_hash', 64);

            $table->unsignedInteger('char_count')->default(0);
            $table->unsignedInteger('token_count')->default(0);

            // pending_review | approved | rejected | failed
            $table->string('status', 50)->default('pending_review');

            $table->text('review_note')->nullable();

            $table->foreignId('approved_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->timestamp('approved_at')->nullable();

            $table->foreignId('rejected_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->timestamp('rejected_at')->nullable();

            $table->timestamps();

            $table->unique(['document_id', 'chunk_index']);
            $table->index('document_id');
            $table->index('status');
            $table->index('content_hash');
            $table->index('approved_by');
            $table->index('rejected_by');
        });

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

        Schema::create('conversations', function (Blueprint $table) {
            $table->id();

            // Для анонимной или session-based работы чата
            $table->string('session_id')->index();

            // На будущее, если захочешь связать conversation с авторизованным пользователем
            $table->foreignId('user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->timestamp('started_at')->nullable();
            $table->timestamp('last_message_at')->nullable();
            $table->timestamp('closed_at')->nullable();

            $table->timestamps();

            $table->index('user_id');
            $table->index('started_at');
            $table->index('last_message_at');
        });

        Schema::create('conversation_messages', function (Blueprint $table) {
            $table->id();

            $table->foreignId('conversation_id')
                ->constrained('conversations')
                ->cascadeOnDelete();

            // user | assistant | system
            $table->string('role', 20);

            $table->longText('content');

            // Можно хранить служебные данные:
            // tokens, latency, model, finish_reason и т.д.
            $table->json('metadata')->nullable();

            $table->timestamps();

            $table->index('conversation_id');
            $table->index('role');
        });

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
};
