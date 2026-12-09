<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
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
    }

    public function down(): void
    {
        Schema::dropIfExists('document_chunks');
    }
};
