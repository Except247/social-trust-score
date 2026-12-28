<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Data\Social\PostAnalysis\SocialClaimExtractedData;
use App\Data\Social\RegisteredSocialPostData;
use App\Models\Claim;
use App\Services\Social\Claim\ClaimRegistrationService;
use App\Services\Social\Subject\SubjectRegistrationService;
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

    public function test_exact_match_skips_embeddings_and_vector_search_even_for_null_embedding(): void
    {
        $subject = app(SubjectRegistrationService::class)->register('GPU');
        $existing = Claim::create(['subject_id' => $subject->id, 'normalized_text' => 'A', 'embedding' => null]);
        DB::connection()->beforeExecuting(function (string $sql): void {
            $this->assertStringNotContainsString('<=>', $sql);
        });

        $claim = app(ClaimRegistrationService::class)->register(
            new SocialClaimExtractedData('Original', ' A ', ' gpu '), $this->post,
        );

        Embeddings::assertNothingGenerated();
        $this->assertSame($existing->id, $claim->id);
        $this->assertNull($claim->fresh()->embedding);
        $this->assertSame($subject->id, $claim->subjectModel->id);
        $this->assertDatabaseCount('claim_occurrences', 1);
    }

    public function test_invalid_version_cannot_use_exact_path(): void
    {
        $this->register('A');
        $post = new RegisteredSocialPostData($this->post->post, $this->post->versionId, false);
        $this->expectException(\InvalidArgumentException::class);
        app(ClaimRegistrationService::class)->register(
            new SocialClaimExtractedData('Original', 'A', 'GPU'), $post,
        );
    }

    public function test_claim_appearing_during_embedding_is_reused_without_vector_search(): void
    {
        $level = DB::transactionLevel();
        $existing = null;
        Embeddings::fake(function () use ($level, &$existing) {
            $this->assertSame($level, DB::transactionLevel());
            $subject = app(SubjectRegistrationService::class)->register('GPU');
            $existing = Claim::create(['subject_id' => $subject->id, 'normalized_text' => 'A']);
            DB::connection()->beforeExecuting(function (string $sql): void {
                $this->assertStringNotContainsString('<=>', $sql);
            });

            return [array_fill(0, 1536, 1.0)];
        })->preventStrayEmbeddings();

        $claim = app(ClaimRegistrationService::class)->register(
            new SocialClaimExtractedData('Original', 'A', 'GPU'), $this->post,
        );
        $this->assertSame($existing->id, $claim->id);
        $this->assertFalse($claim->wasRecentlyCreated);
    }

    public function test_version_is_revalidated_after_embedding(): void
    {
        Embeddings::fake(function () {
            DB::table('social_post_versions')->where('id', $this->post->versionId)->update(['text' => 'Changed']);

            return [array_fill(0, 1536, 1.0)];
        })->preventStrayEmbeddings();

        $this->expectException(\InvalidArgumentException::class);
        app(ClaimRegistrationService::class)->register(
            new SocialClaimExtractedData('Original', 'A', 'GPU'), $this->post,
        );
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
        $subject = app(SubjectRegistrationService::class)->register('GPU');
        // Introduce the colliding row only after both exact probes have missed.
        DB::connection()->beforeExecuting(static function (string $sql) use ($subject): void {
            if (str_starts_with(ltrim($sql), 'INSERT INTO claims ')) {
                Claim::create(['subject_id' => $subject->id, 'normalized_text' => 'A']);
            }
        });

        try {
            $this->register('B', 1);
            $this->fail('Expected a digest conflict');
        } catch (RuntimeException $exception) {
            $this->assertSame('Claim conflict without an exact text match.', $exception->getMessage());
        }

        $this->assertDatabaseEmpty('claims');
        $this->assertDatabaseEmpty('claim_occurrences');
        Claim::create(['subject_id' => $subject->id, 'normalized_text' => 'A']);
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
