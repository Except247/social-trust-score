<?php

namespace Tests\Feature\Infrastructure;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;
use App\Models\User;

class DatabaseIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_schema_is_initialized(): void
    {
        $this->assertTrue(Schema::hasTable('migrations'));
        $this->assertTrue(Schema::hasTable('users'));
        $this->assertTrue(Schema::hasTable('social_posts'));
        $this->assertTrue(Schema::hasTable('claims'));
        $this->assertTrue(Schema::hasTable('claim_occurrences'));
        $this->assertTrue(Schema::hasTable('claim_verifications'));

        $this->assertTrue(
            Schema::hasColumn('claims', 'embedding')
        );
    }

    public function test_pgvector_extension_is_available(): void
    {
        $result = DB::selectOne(
            "SELECT '[1,0,0]'::vector <=> '[1,0,0]'::vector AS distance"
        );

        $this->assertEqualsWithDelta(
            0.0,
            (float) $result->distance,
            0.000001
        );
    }

    public function test_user_can_be_created(): void
    {
        $this->assertDatabaseEmpty('users');
        User::factory()->create([
            'email' => 'isolation@example.invalid',
        ]);

        $this->assertDatabaseHas('users', [
            'email' => 'isolation@example.invalid',
        ]);
    }

    public function test_database_starts_without_test_users(): void
    {
        $this->assertDatabaseEmpty('users');
    }
}
