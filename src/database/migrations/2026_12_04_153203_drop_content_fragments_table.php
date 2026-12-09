<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('LOCK TABLE content_fragments IN ACCESS EXCLUSIVE MODE');
        }

        if (DB::table('content_fragments')->exists()) {
            throw new RuntimeException('Cannot drop non-empty content_fragments. Review and archive its data first.');
        }

        Schema::drop('content_fragments');
    }

    public function down(): void
    {
        (require __DIR__.'/2026_07_21_000010_create_content_fragments_table.php')->up();
    }
};
