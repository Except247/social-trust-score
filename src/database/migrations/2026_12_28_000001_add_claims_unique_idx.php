<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE EXTENSION IF NOT EXISTS pgcrypto');
        DB::statement('LOCK TABLE claims IN SHARE MODE');

        $invalid = DB::table('claims')->whereNull('subject_id')->orWhereNull('normalized_text')->value('id');
        if ($invalid !== null) {
            throw new RuntimeException("Claim {$invalid} has a NULL registration key. Resolve before migration.");
        }

        $conflict = DB::selectOne(<<<'SQL'
            SELECT min(id) AS first_id, max(id) AS last_id
            FROM claims
            GROUP BY subject_id, digest(normalized_text, 'sha256')
            HAVING count(*) > 1
            LIMIT 1
            SQL);
        if ($conflict !== null) {
            throw new RuntimeException("Claims {$conflict->first_id} and {$conflict->last_id} share a subject and digest. Resolve before migration.");
        }

        DB::statement("CREATE UNIQUE INDEX claims_unique_idx ON claims (subject_id, digest(normalized_text, 'sha256'))");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX claims_unique_idx');
    }
};
