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
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('LOCK TABLE social_posts, social_post_versions IN ACCESS EXCLUSIVE MODE');
        }

        if (DB::table('social_posts')->whereNotNull('last_analyzed_at')->exists()) {
            throw new RuntimeException('Cannot remove last_analyzed_at while it contains timestamps.');
        }

        $badPointer = DB::table('social_posts as p')
            ->whereNotNull('p.current_version_id')
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('social_post_versions as v')
                ->whereColumn('v.id', 'p.current_version_id')->whereColumn('v.social_post_id', 'p.id'))
            ->exists();

        $missingPointer = DB::table('social_posts as p')
            ->whereNull('p.current_version_id')
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('social_post_versions as v')
                ->whereColumn('v.social_post_id', 'p.id'))
            ->exists();

        $badFlag = DB::table('social_post_versions as v')
            ->join('social_posts as p', 'p.id', '=', 'v.social_post_id')
            ->whereRaw('v.is_current IS DISTINCT FROM (v.id IS NOT DISTINCT FROM p.current_version_id)')
            ->exists();

        if ($badPointer || $missingPointer || $badFlag) {
            throw new RuntimeException('Cannot remove is_current while publication pointers and version flags are inconsistent.');
        }

        Schema::table('social_posts', function (Blueprint $table) {
            $table->dropIndex(['last_analyzed_at']);
            $table->dropColumn('last_analyzed_at');
        });

        Schema::table('social_post_versions', function (Blueprint $table) {
            $table->dropIndex(['social_post_id', 'is_current']);
            $table->dropColumn('is_current');
        });
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('LOCK TABLE social_posts, social_post_versions IN ACCESS EXCLUSIVE MODE');
        }

        (require __DIR__.'/2026_07_22_000012_add_last_analyzed_at_to_social_posts_table.php')->up();

        Schema::table('social_post_versions', function (Blueprint $table) {
            $table->boolean('is_current')->default(true);
            $table->index(['social_post_id', 'is_current']);
        });

        DB::statement('UPDATE social_post_versions SET is_current = EXISTS (
            SELECT 1 FROM social_posts
            WHERE social_posts.id = social_post_versions.social_post_id
              AND social_posts.current_version_id = social_post_versions.id
        )');
    }
};
