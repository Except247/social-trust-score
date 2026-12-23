<?php

declare(strict_types=1);

namespace Tests\Feature\Concurrency;

use App\Models\Claim;
use App\Models\ClaimOccurrence;
use App\Models\Subject;
use Database\Seeders\SocialPlatformSeeder;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;
use Tests\Support\Fixtures\SocialPostFixture;
use Tests\TestCase;

final class ClaimRegistrationConcurrencyTest extends TestCase
{
    use DatabaseTruncation;

    public function test_concurrent_registration_creates_duplicate_claims(): void
    {
        $this->seed(SocialPlatformSeeder::class);

        $subjectName = 'NVIDIA RTX 6090';
        $text = 'NVIDIA RTX 6090 will have 48 GB of memory.';

        $subject = Subject::query()->create([
            'name' => $subjectName,
            'normalized_name' => mb_strtolower($subjectName),
        ]);

        $postA = SocialPostFixture::register(
            postId: '100001',
            authorId: '200001',
            text: $text,
        );

        $postB = SocialPostFixture::register(
            postId: '100002',
            authorId: '200002',
            text: $text,
        );

        $this->assertSame(0, DB::transactionLevel());
        $this->assertDatabaseEmpty('claims');
        $this->assertDatabaseEmpty('claim_occurrences');

        $barrierDirectory = sys_get_temp_dir()
            . '/claim-registration-'
            . bin2hex(random_bytes(16));

        File::makeDirectory($barrierDirectory, 0700);

        $processA = $this->makeWorker(
            participantId: 'worker-a',
            barrierDirectory: $barrierDirectory,
            postId: '100001',
            authorId: '200001',
            versionId: $postA->versionId,
            text: $text,
            subject: $subjectName,
        );

        $processB = $this->makeWorker(
            participantId: 'worker-b',
            barrierDirectory: $barrierDirectory,
            postId: '100002',
            authorId: '200002',
            versionId: $postB->versionId,
            text: $text,
            subject: $subjectName,
        );

        try {
            $processA->start();
            $processB->start();

            $processA->wait();
            $processB->wait();

            $this->assertTrue(
                $processA->isSuccessful(),
                $processA->getErrorOutput(),
            );

            $this->assertTrue(
                $processB->isSuccessful(),
                $processB->getErrorOutput(),
            );

            $resultA = json_decode(
                $processA->getOutput(),
                true,
                512,
                JSON_THROW_ON_ERROR,
            );

            $resultB = json_decode(
                $processB->getOutput(),
                true,
                512,
                JSON_THROW_ON_ERROR,
            );

            $this->assertNotSame(
                $resultA['backend_pid'],
                $resultB['backend_pid'],
            );

            $this->assertFileExists(
                $barrierDirectory . '/worker-a.ready',
            );

            $this->assertFileExists(
                $barrierDirectory . '/worker-b.ready',
            );

            $this->assertNotSame(
                $resultA['claim_id'],
                $resultB['claim_id'],
            );

            $this->assertDatabaseCount('subjects', 1);
            $this->assertDatabaseCount('claims', 2);
            $this->assertDatabaseCount('claim_occurrences', 2);

            $this->assertSame(
                2,
                Claim::query()
                    ->where('subject_id', $subject->id)
                    ->where('normalized_text', $text)
                    ->count(),
            );

            $this->assertDatabaseHas('claim_occurrences', [
                'claim_id' => $resultA['claim_id'],
                'social_post_version_id' => $postA->versionId,
                'original_text' => $text,
            ]);

            $this->assertDatabaseHas('claim_occurrences', [
                'claim_id' => $resultB['claim_id'],
                'social_post_version_id' => $postB->versionId,
                'original_text' => $text,
            ]);
        } finally {
            $processA->stop();
            $processB->stop();

            File::deleteDirectory($barrierDirectory);
        }
    }

    private function makeWorker(
        string $participantId,
        string $barrierDirectory,
        string $postId,
        string $authorId,
        int $versionId,
        string $text,
        string $subject,
    ): Process {
        return new Process(
            command: [
                PHP_BINARY,
                base_path(
                    'tests/Support/Concurrency/claim-registration-worker.php',
                ),
                $participantId,
                $barrierDirectory,
                $postId,
                $authorId,
                (string) $versionId,
                $text,
                $subject,
            ],
            cwd: base_path(),
            env: [
                'APP_ENV' => 'testing',
                'DB_CONNECTION' => 'pgsql',
                'DB_HOST' => 'postgres',
                'DB_PORT' => '5432',
                'DB_DATABASE' => 'ai_kb_testing',
                'DB_USERNAME' => 'ai_kb_test_user',
                'DB_PASSWORD' => (string) config(
                    'database.connections.pgsql.password',
                ),
                'DB_URL' => '',
                'CACHE_STORE' => 'array',
                'SESSION_DRIVER' => 'array',
                'QUEUE_CONNECTION' => 'sync',
                'MAIL_MAILER' => 'array',
                'OPENAI_API_KEY' => 'testing-openai-key',
                'TWITTER_BEARER' => 'testing-twitter-token',
                'XDEBUG_MODE' => 'off',
            ],
            timeout: 30,
        );
    }

    protected function tearDown(): void
    {
        try {
            parent::tearDown();
        } finally {
            RefreshDatabaseState::$migrated = false;
        }
    }
}
