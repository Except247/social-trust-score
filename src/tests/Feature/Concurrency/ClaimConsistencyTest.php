<?php

declare(strict_types=1);

namespace Tests\Feature\Concurrency;

use App\Data\Social\PostAnalysis\SocialClaimExtractedData;
use App\Data\Social\RegisteredSocialPostData;
use App\Models\Claim;
use App\Services\Social\Claim\ClaimRegistrationService;
use App\Services\Social\Subject\SubjectRegistrationService;
use Database\Seeders\SocialPlatformSeeder;
use Illuminate\Database\Connection;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Laravel\Ai\Embeddings;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\Fixtures\SocialPostFixture;
use Tests\TestCase;

final class ClaimConsistencyTest extends TestCase
{
    use DatabaseTruncation;

    private Connection $peer;
    private RegisteredSocialPostData $post;
    private Claim $candidate;
    private bool $triggered = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SocialPlatformSeeder::class);
        $this->post = SocialPostFixture::register('100001', '200001', 'Original');
        $subject = app(SubjectRegistrationService::class)->register('GPU');
        $vector = array_fill(0, 1536, 1.0);
        $this->candidate = Claim::create([
            'subject_id' => $subject->id, 'normalized_text' => 'A', 'embedding' => $vector,
        ]);
        Embeddings::fake([[$vector]])->preventStrayEmbeddings();
        $this->peer = DB::build(config('database.connections.pgsql'));
        $this->assertNotSame(DB::scalar('select pg_backend_pid()'), $this->peer->scalar('select pg_backend_pid()'));
        $this->peer->statement("SET lock_timeout = '250ms'");
        $this->peer->statement("SET statement_timeout = '2s'");
    }

    protected function tearDown(): void
    {
        try {
            $this->peer->disconnect();
            parent::tearDown();
        } finally {
            RefreshDatabaseState::$migrated = false;
        }
    }

    // Synchronous barrier: peer commits (or times out) before A runs the next statement.
    private function afterQuery(string $fragment, callable $action): void
    {
        DB::listen(function (QueryExecuted $event) use ($fragment, $action): void {
            if (! $this->triggered && $event->connection === DB::connection() && str_contains($event->sql, $fragment)) {
                $this->triggered = true;
                $action();
            }
        });
    }

    private function register(string $text = 'A'): Claim
    {
        return app(ClaimRegistrationService::class)->register(
            new SocialClaimExtractedData('Original', $text, 'GPU'), $this->post,
        );
    }

    public static function versions(): iterable
    {
        yield ['A', 'update'];
        yield ['B', 'update'];
        yield ['A', 'delete'];
    }

    #[DataProvider('versions')]
    public function test_stale_version_is_rejected(string $text, string $operation): void
    {
        $this->afterQuery('candidate_text', function () use ($operation): void {
            $row = $this->peer->table('social_post_versions')->where('id', $this->post->versionId);
            $this->assertSame(1, $operation === 'delete' ? $row->delete() : $row->update(['text' => 'Changed']));
        });

        try {
            $this->register($text);
            $this->fail('Stale version accepted');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('registered version', $e->getMessage());
        }
        $this->assertTrue($this->triggered);
        $this->assertDatabaseEmpty('claim_occurrences');
        $this->assertDatabaseCount('claims', 1);
    }

    public static function protectedRows(): iterable
    {
        yield ['A', 'social_post_versions', ['text' => 'Changed']];
        yield ['B', 'social_post_versions', ['text' => 'Changed']];
        yield ['A', 'social_posts', ['external_id' => 'other']];
        yield ['A', 'social_platforms', ['code' => 'other']];
        yield ['A', 'subjects', ['normalized_name' => 'renamed']];
        yield ['B', 'subjects', null];
        yield ['A', 'claims', ['normalized_text' => 'Changed']];
        yield ['B', 'claims', ['embedding' => null]];
    }

    #[DataProvider('protectedRows')]
    public function test_verified_rows_stay_locked(string $text, string $table, ?array $change): void
    {
        $this->afterQuery('from "claim_occurrences"', function () use ($table, $change): void {
            $row = $this->peer->table($table);
            if ($table === 'social_platforms') {
                $row->where('id', DB::table('social_posts')->sole()->platform_id);
            }
            try {
                $change === null ? $row->delete() : $row->update($change);
                $this->fail("Unprotected $table");
            } catch (QueryException $e) {
                $this->assertSame('55P03', $e->getCode());
            }
        });
        $claim = $this->register($text);
        $this->assertTrue($this->triggered);
        $this->assertSame($this->candidate->id, $claim->id);
        $this->assertSame('gpu', $claim->subjectModel->normalized_name);
        $this->assertDatabaseHas('claim_occurrences', [
            'claim_id' => $claim->id, 'social_post_version_id' => $this->post->versionId,
        ]);
        if ($text === 'A') {
            Embeddings::assertNothingGenerated();
        }
    }

    public static function changes(): iterable
    {
        yield ['A', null];
        yield ['B', ['normalized_text' => 'Unrelated']];
        yield ['B', ['embedding' => null]];
        yield ['B', ['subject_id' => null]];
        yield ['B', null];
    }

    #[DataProvider('changes')]
    public function test_changed_candidate_aborts_registration(string $text, ?array $change): void
    {
        $this->afterQuery($text === 'A' ? 'candidate_text' : '<=>', function () use ($change): void {
            $row = $this->peer->table('claims')->where('id', $this->candidate->id);
            $this->assertSame(1, $change === null ? $row->delete() : $row->update($change));
        });
        try {
            $this->register($text);
            $this->fail('Stale candidate accepted');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('claim changed during registration', $e->getMessage());
        }
        $this->assertTrue($this->triggered);
        $this->assertDatabaseEmpty('claim_occurrences');
        $this->assertDatabaseCount('claims', $change === null ? 0 : 1);
        if ($text === 'A') {
            Embeddings::assertNothingGenerated();
        }
    }

    public function test_late_exact_match_takes_priority_over_semantic_candidate(): void
    {
        $this->afterQuery('<=>', function (): void {
            $this->peer->table('claims')->insert([
                'subject_id' => $this->candidate->subject_id, 'normalized_text' => 'B',
            ]);
        });
        $claim = $this->register('B');
        $this->assertTrue($this->triggered);
        $this->assertFalse($claim->wasRecentlyCreated);
        $this->assertSame('B', $claim->normalized_text);
        $this->assertSame($claim->id, DB::table('claim_occurrences')->sole()->claim_id);
    }

    public function test_conflict_winner_is_locked_until_outer_rollback(): void
    {
        $this->candidate->update(['embedding' => null]);
        $this->afterQuery('<=>', function (): void {
            $this->peer->table('claims')->insert([
                'subject_id' => $this->candidate->subject_id, 'normalized_text' => 'B',
            ]);
        });
        DB::beginTransaction();
        try {
            $claim = $this->register('B');
            $this->assertTrue($this->triggered);
            $this->assertFalse($claim->wasRecentlyCreated);
            $this->assertSame('B', $claim->normalized_text);
            $this->assertSame($claim->id, DB::table('claim_occurrences')->sole()->claim_id);
            try {
                $this->peer->table('claims')->where('id', $claim->id)->update(['normalized_text' => 'Changed']);
                $this->fail('Conflict winner was not protected');
            } catch (QueryException $e) {
                $this->assertSame('55P03', $e->getCode());
            }
        } finally {
            DB::rollBack();
        }
        $this->assertDatabaseEmpty('claim_occurrences');
        $this->assertDatabaseHas('claims', ['id' => $claim->id, 'normalized_text' => 'B']);
    }

    public function test_outer_rollback_cancels_successful_registration(): void
    {
        DB::beginTransaction();
        try {
            $claim = app(ClaimRegistrationService::class)->register(
                new SocialClaimExtractedData('Original', 'New', 'CPU'), $this->post,
            );
            $this->assertTrue($claim->wasRecentlyCreated);
            $this->assertDatabaseCount('claim_occurrences', 1);
            $this->assertSame(0, $this->peer->table('claim_occurrences')->count());
        } finally {
            DB::rollBack();
        }
        $this->assertDatabaseEmpty('claim_occurrences');
        $this->assertDatabaseCount('claims', 1);
        $this->assertDatabaseCount('subjects', 1);
    }
}
