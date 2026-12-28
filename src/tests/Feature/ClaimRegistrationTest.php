<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Data\Social\PostAnalysis\SocialClaimExtractedData;
use App\Data\Social\RegisteredSocialPostData;
use App\Models\Claim;
use App\Services\Social\Claim\ClaimRegistrationService;
use Database\Seeders\SocialPlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Ai\Embeddings;
use RuntimeException;
use Tests\Support\Fixtures\SocialPostFixture;
use Tests\TestCase;

final class ClaimRegistrationTest extends TestCase
{
    use RefreshDatabase;

    private RegisteredSocialPostData $post;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SocialPlatformSeeder::class);
        $this->post = SocialPostFixture::register('100001', '200001', 'Original');
    }

    private function register(string $text, int $axis = 0, string $subject = 'GPU'): Claim
    {
        $vector = array_fill(0, 1536, 0.0);
        $vector[$axis] = 1.0;
        Embeddings::fake([[$vector]])->preventStrayEmbeddings();

        return app(ClaimRegistrationService::class)->register(
            new SocialClaimExtractedData('Original', $text, $subject),
            $this->post,
        );
    }

    public function test_exact_repeat_with_orthogonal_embedding_reuses_id(): void
    {
        $first = $this->register("  GPU's memory  ");
        $this->assertTrue($first->wasRecentlyCreated);
        $this->assertTrue($first->exists);
        $this->assertFalse($first->isDirty());
        $this->assertSame("GPU's memory", $first->fresh()->normalized_text);
        $repeat = $this->register("GPU's memory", 1, ' gpu ');
        $this->assertFalse($repeat->wasRecentlyCreated);
        $this->assertSame($first->id, $repeat->id);
        $this->assertEquals($first->embedding, $repeat->embedding);
        $this->assertDatabaseCount('claims', 1);
        $this->assertDatabaseCount('claim_occurrences', 1);
    }

    public function test_subject_and_text_are_independent_parts_of_key(): void
    {
        $first = $this->register('A');
        $other = $this->register('A', 0, 'CPU');
        $second = $this->register('B', 1);
        $this->assertNotSame($first->subject_id, $other->subject_id);
        $this->assertSame($first->subject_id, $second->subject_id);
        $this->assertDatabaseCount('claims', 3);
        $this->assertSame($first->id, $this->register('A', 1)->id);
    }

    public function test_semantic_match_still_reuses_a_different_text(): void
    {
        $first = $this->register('A');
        $this->assertSame($first->id, $this->register('Paraphrase')->id);
        $this->assertDatabaseCount('claims', 1);
    }

    public function test_occurrence_failure_rolls_back_only_registration(): void
    {
        $level = DB::transactionLevel();
        DB::connection()->beforeExecuting(static function (string $sql): void {
            if (str_starts_with($sql, 'insert into "claim_occurrences"')) {
                throw new RuntimeException('Occurrence failed');
            }
        });

        try {
            $this->register('A');
            $this->fail('Expected failure');
        } catch (RuntimeException $exception) {
            $this->assertSame('Occurrence failed', $exception->getMessage());
        }

        $this->assertSame($level, DB::transactionLevel());
        $this->assertDatabaseEmpty('claims');
        $this->assertDatabaseEmpty('subjects');
        $this->assertDatabaseHas('social_post_versions', ['id' => $this->post->versionId]);
    }

    public function test_digest_collision_never_returns_an_unrelated_id(): void
    {
        // Transaction-local search path and matching test index force a real PostgreSQL conflict.
        DB::statement('CREATE SCHEMA collision_test');
        DB::statement('SET LOCAL search_path = collision_test, public');
        DB::statement(<<<'SQL'
            CREATE FUNCTION collision_test.digest(text, text) RETURNS bytea
            LANGUAGE plpgsql IMMUTABLE AS $$ BEGIN RETURN 'constant'::bytea; END $$
            SQL);
        DB::statement("CREATE UNIQUE INDEX collision_idx ON claims (subject_id, digest(normalized_text, 'sha256'))");
        $this->register('A');

        try {
            $this->register('B', 1);
            $this->fail('Expected a digest conflict');
        } catch (RuntimeException $exception) {
            $this->assertSame('Claim conflict without an exact text match.', $exception->getMessage());
        }

        $this->assertSame('A', Claim::query()->sole()->normalized_text);
        $this->assertDatabaseCount('claim_occurrences', 1);
        $this->expectExceptionMessage('Claim digest collision.');
        $this->register('B');
    }

    public function test_migration_stops_on_null_key(): void
    {
        $migration = require database_path('migrations/2026_12_28_000001_add_claims_unique_idx.php');
        $migration->down();
        DB::table('claims')->insert(['normalized_text' => 'A']);
        $this->expectExceptionMessage('NULL registration key');
        $migration->up();
    }

    public function test_migration_rollback_preserves_data_and_rejects_duplicate_keys(): void
    {
        $migration = require database_path('migrations/2026_12_28_000001_add_claims_unique_idx.php');
        $claim = $this->register('A');
        $migration->down();
        $this->assertSame('A', $claim->fresh()->normalized_text);
        $migration->up();
        $migration->down();
        $claim->replicate()->save();
        $this->expectExceptionMessage('share a subject and digest');
        $migration->up();
    }
}
