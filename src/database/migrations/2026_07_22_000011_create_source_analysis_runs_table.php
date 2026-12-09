<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('source_analysis_runs', function (Blueprint $table) {
            $table->id();
            $table->string('input_type', 30);
            $table->text('input_url')->nullable();
            $table->foreignId('social_post_id')->nullable()->constrained('social_posts')->nullOnDelete();
            $table->string('status', 40);
            $table->string('analysis_mode', 40);
            $table->string('source_transport', 40)->nullable();
            $table->string('parser_version', 100)->nullable();
            $table->timestampTz('started_at');
            $table->timestampTz('completed_at')->nullable();
            $table->timestampTz('failed_at')->nullable();
            $table->string('error_code', 100)->nullable();
            $table->text('error_message')->nullable();
            $table->jsonb('request_payload')->nullable();
            $table->jsonb('result_summary')->nullable();
            $table->timestamps();

            $table->index(['status', 'started_at']);
            $table->index(['social_post_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('source_analysis_runs');
    }
};
