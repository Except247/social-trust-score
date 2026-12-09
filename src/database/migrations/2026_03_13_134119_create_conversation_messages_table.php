<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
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
    }

    public function down(): void
    {
        Schema::dropIfExists('conversation_messages');
    }
};
