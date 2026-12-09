<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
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
    }

    public function down(): void
    {
        Schema::dropIfExists('documents');
    }
};
