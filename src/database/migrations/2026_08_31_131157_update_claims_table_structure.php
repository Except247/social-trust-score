<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('claims', function (Blueprint $table) {
            $table->dropForeign(['social_post_id']);
            $table->dropForeign(['social_post_version_id']);
            $table->dropForeign(['account_id']);

            $table->dropColumn([
                'social_post_id',
                'social_post_version_id',
                'account_id',
                'type',
                'original_text',
                'predicate',
                'expected_value',
                'confidence',
                'status',
                'extractor',
                'extractor_version',
                'extraction_metadata',
            ]);

            $table->vector(
                'embedding',
                dimensions: 1536,
            )->nullable();

            $table->index('subject');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('claims', function (Blueprint $table) {
            $table->dropIndex(['subject']);
            $table->dropColumn('embedding');
        });
    }
};
