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
            DB::statement('LOCK TABLE source_analysis_runs IN ACCESS EXCLUSIVE MODE');
        }

        if (DB::table('source_analysis_runs')->exists()) {
            throw new RuntimeException('Cannot drop non-empty source_analysis_runs. Review and archive its data first.');
        }

        Schema::drop('source_analysis_runs');
    }

    public function down(): void
    {
        (require __DIR__.'/2026_07_22_000011_create_source_analysis_runs_table.php')->up();
    }
};
