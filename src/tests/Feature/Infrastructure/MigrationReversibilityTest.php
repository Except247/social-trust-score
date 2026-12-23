<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure;

use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class MigrationReversibilityTest extends TestCase
{
    public function test_database_schema_can_be_rolled_back_and_recreated(): void
    {
        $this->assertSame(0, DB::transactionLevel());

        RefreshDatabaseState::$migrated = false;

        try {
            $this->artisan('migrate:fresh', [
                '--force' => true,
            ])->assertExitCode(0);

            $initialSnapshot = $this->getSchemaSnapshot();

            $this->assertNotEmpty(
                $initialSnapshot['tables'],
            );

            $this->assertGreaterThan(
                0,
                DB::table('migrations')->count(),
            );

            $this->artisan('migrate:rollback', [
                '--force' => true,
            ])->assertExitCode(0);

            $this->assertDatabaseEmpty('migrations');

            $remainingTables = DB::select(
                "SELECT tablename
                 FROM pg_tables
                 WHERE schemaname = 'public'
                 ORDER BY tablename"
            );

            $this->assertSame(
                ['migrations'],
                array_column($remainingTables, 'tablename'),
            );

            $this->artisan('migrate', [
                '--force' => true,
            ])->assertExitCode(0);

            $restoredSnapshot = $this->getSchemaSnapshot();

            $this->assertSame(
                $initialSnapshot,
                $restoredSnapshot,
                'Database schema differs after rollback and migration.',
            );
        } finally {
            RefreshDatabaseState::$migrated = false;
        }
    }

    private function getSchemaSnapshot(): array
    {
        return [
            'tables' => $this->selectRows(
                "SELECT tablename
                 FROM pg_tables
                 WHERE schemaname = 'public'
                 ORDER BY tablename"
            ),

            'columns' => $this->selectRows(
                "SELECT
                    c.table_name,
                    c.column_name,
                    c.ordinal_position,
                    pg_catalog.format_type(
                        a.atttypid,
                        a.atttypmod
                    ) AS column_type,
                    c.is_nullable,
                    c.column_default,
                    c.is_identity,
                    c.identity_generation
                 FROM information_schema.columns c
                 JOIN pg_namespace n
                    ON n.nspname = c.table_schema
                 JOIN pg_class t
                    ON t.relnamespace = n.oid
                    AND t.relname = c.table_name
                 JOIN pg_attribute a
                    ON a.attrelid = t.oid
                    AND a.attname = c.column_name
                 WHERE c.table_schema = 'public'
                 ORDER BY
                    c.table_name,
                    c.ordinal_position"
            ),

            'indexes' => $this->selectRows(
                "SELECT
                    tablename,
                    indexname,
                    indexdef
                 FROM pg_indexes
                 WHERE schemaname = 'public'
                 ORDER BY tablename, indexname"
            ),

            'constraints' => $this->selectRows(
                "SELECT
                    t.relname AS table_name,
                    c.conname AS constraint_name,
                    c.contype AS constraint_type,
                    pg_get_constraintdef(c.oid)
                        AS constraint_definition
                 FROM pg_constraint c
                 JOIN pg_class t
                    ON t.oid = c.conrelid
                 JOIN pg_namespace n
                    ON n.oid = t.relnamespace
                 WHERE n.nspname = 'public'
                 ORDER BY t.relname, c.conname"
            ),
        ];
    }

    private function selectRows(string $sql): array
    {
        return array_map(
            static fn (object $row): array => (array) $row,
            DB::select($sql),
        );
    }
}
