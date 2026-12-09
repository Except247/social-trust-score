<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('LOCK TABLE social_post_versions, raw_social_post_payloads, social_post_media IN ACCESS EXCLUSIVE MODE');
        }

        foreach (['raw_social_post_payloads', 'social_post_media'] as $table) {
            if (DB::table($table)->exists()) {
                throw new RuntimeException("Cannot drop non-empty table {$table}. Review and archive or migrate its data first.");
            }
        }

        Schema::create('social_post_version_media', function (Blueprint $table) {
            $table->foreignId('social_post_version_id')->constrained()->cascadeOnDelete();
            $table->foreignId('media_asset_id')->constrained()->cascadeOnDelete()->index();
            $table->unsignedInteger('position');
            $table->jsonb('metadata')->nullable();
            $table->timestamps();

            $table->primary(['social_post_version_id', 'media_asset_id'], 'post_version_media_primary');
            $table->unique(['social_post_version_id', 'position'], 'post_version_media_position_unique');
        });

        Schema::table('social_post_versions', function (Blueprint $table) {
            $table->dropForeign(['raw_payload_id']);
            $table->dropColumn('raw_payload_id');
            $table->dropUnique(['social_post_id', 'content_hash']);
        });

        Schema::drop('social_post_media');
        Schema::drop('raw_social_post_payloads');
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('LOCK TABLE social_post_versions, social_post_version_media IN ACCESS EXCLUSIVE MODE');
        }

        if (DB::table('social_post_version_media')->exists() || DB::table('social_post_versions')
            ->select('social_post_id', 'content_hash')
            ->groupBy('social_post_id', 'content_hash')
            ->havingRaw('COUNT(*) > 1')
            ->exists()) {
            throw new RuntimeException('Cannot roll back version media or repeated historical hashes to the old schema.');
        }

        (require __DIR__.'/2026_07_20_000003_create_raw_social_post_payloads_table.php')->up();
        (require __DIR__.'/2026_07_20_000008_create_social_post_media_table.php')->up();

        Schema::table('social_post_versions', function (Blueprint $table) {
            $table->foreignId('raw_payload_id')->nullable()->constrained('raw_social_post_payloads')->nullOnDelete();
            $table->unique(['social_post_id', 'content_hash']);
        });

        Schema::drop('social_post_version_media');
    }
};
