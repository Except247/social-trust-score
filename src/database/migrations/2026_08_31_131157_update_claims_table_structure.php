<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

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
        if (DB::getDriverName() === 'pgsql') {
            DB::statement(
                'LOCK TABLE claims IN ACCESS EXCLUSIVE MODE',
            );
        }

        if (DB::table('claims')->exists()) {
            throw new RuntimeException(
                'Cannot restore the legacy claims schema '
                . 'while claims contains data.',
            );
        }

        Schema::table('claims', function (Blueprint $table) {
            $table->dropIndex(['subject']);
            $table->dropColumn('embedding');

            $table->foreignId('social_post_id')
                ->constrained('social_posts')
                ->cascadeOnDelete();

            $table->foreignId('social_post_version_id')
                ->constrained('social_post_versions')
                ->cascadeOnDelete();

            $table->foreignId('account_id')
                ->constrained('social_accounts')
                ->restrictOnDelete();

            $table->string('type', 30);
            $table->text('original_text');
            $table->string('predicate')->nullable();
            $table->jsonb('expected_value')->nullable();
            $table->decimal('confidence', 5, 4);
            $table->string('status', 30);
            $table->string('extractor', 100);
            $table->string('extractor_version', 50);
            $table->jsonb('extraction_metadata')->nullable();

            $table->unique(
                [
                    'social_post_version_id',
                    'extractor',
                    'extractor_version',
                    'original_text',
                ],
                'claims_extraction_unique',
            );

            $table->index([
                'social_post_id',
                'social_post_version_id',
            ]);

            $table->index([
                'account_id',
                'status',
            ]);
        });
    }
};
