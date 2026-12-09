<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('claim_verifications', function (Blueprint $table) {
            $table->id();

            $table
                ->foreignId('claim_id')
                ->constrained('claims')
                ->cascadeOnDelete();

            $table->string('status');
            $table->string('verdict')->nullable();

            $table->float('confidence')->nullable();

            $table->timestamp('checked_at')->nullable();

            $table->timestamps();

            $table->index(['claim_id', 'checked_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('claim_verifications');
    }
};
