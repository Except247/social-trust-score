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
            DB::statement('LOCK TABLE claims IN ACCESS EXCLUSIVE MODE');
            DB::statement('LOCK TABLE subjects IN SHARE MODE');
        }

        $conflict = DB::table('claims')
            ->join('subjects', 'subjects.id', '=', 'claims.subject_id')
            ->whereNotNull('claims.subject')
            ->whereColumn('claims.subject', '<>', 'subjects.name')
            ->value('claims.id');

        if ($conflict !== null) {
            throw new RuntimeException("Claim {$conflict} has conflicting Subject values. Resolve them before dropping claims.subject.");
        }

        $links = [];
        $claims = DB::table('claims')->whereNull('subject_id')->whereNotNull('subject')->lazyById();

        foreach ($claims as $claim) {
            // Match the existing Subject registration normalization.
            $normalized = mb_strtolower(trim($claim->subject));
            $matches = $normalized === '' ? [] : DB::table('subjects')
                ->where('normalized_name', $normalized)->limit(2)->pluck('id')->all();

            if (count($matches) !== 1) {
                throw new RuntimeException("Claim {$claim->id} has no unambiguous Subject match. Resolve it before dropping claims.subject.");
            }

            $links[$claim->id] = $matches[0];
        }

        foreach ($links as $claimId => $subjectId) {
            DB::table('claims')->where('id', $claimId)->update(['subject_id' => $subjectId]);
        }

        Schema::table('claims', function (Blueprint $table) {
            $table->dropIndex(['subject']);
            $table->dropColumn('subject');
        });
    }

    public function down(): void
    {
        Schema::table('claims', function (Blueprint $table) {
            $table->string('subject')->nullable()->index();
        });

        DB::statement('UPDATE claims SET subject = (SELECT name FROM subjects WHERE subjects.id = claims.subject_id) WHERE subject_id IS NOT NULL');
    }
};
