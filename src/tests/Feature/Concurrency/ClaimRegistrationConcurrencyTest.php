<?php

declare(strict_types=1);

namespace Tests\Feature\Concurrency;

use App\Models\Claim;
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

    private const int PARTICIPANTS = 32;

    public function test_concurrent_registration_creates_one_claim(): void
    {
        $this->seed(SocialPlatformSeeder::class);

        $subjectName = 'NVIDIA RTX 6090';
        $text = 'NVIDIA RTX 6090 will have 48 GB of memory.';

        $subject = Subject::query()->create([
            'name' => $subjectName,
            'normalized_name' => mb_strtolower($subjectName),
        ]);

        $this->assertSame(0, DB::transactionLevel());
        $this->assertDatabaseEmpty('claims');
        $directory = sys_get_temp_dir().'/claim-registration-'.bin2hex(random_bytes(16));
        File::makeDirectory($directory, 0700);
        $workers = [];
        $versions = [];

        try {
            for ($i = 1; $i <= self::PARTICIPANTS; $i++) {
                $postId = (string) (100000 + $i);
                $authorId = (string) (200000 + $i);
                $post = SocialPostFixture::register($postId, $authorId, $text);
                $versions[] = $post->versionId;
                $workers[] = $this->makeWorker(
                    "worker-$i", $directory, $postId, $authorId, $post->versionId, $text, $subjectName,
                );
            }

            foreach ($workers as $worker) {
                $worker->start();
            }

            $results = [];
            foreach ($workers as $worker) {
                $worker->wait();
                $this->assertTrue($worker->isSuccessful(), $worker->getErrorOutput());
                $results[] = json_decode($worker->getOutput(), true, 512, JSON_THROW_ON_ERROR);
            }

            $this->assertCount(self::PARTICIPANTS, array_unique(array_column($results, 'backend_pid')));
            $this->assertCount(self::PARTICIPANTS, glob($directory.'/*.ready'));
            $this->assertCount(1, array_keys(array_column($results, 'created'), true, true));
            $this->assertCount(31, array_keys(array_column($results, 'created'), false, true));
            $claim = Claim::query()->sole();
            $this->assertSame($subject->id, $claim->subject_id);
            $this->assertSame($text, $claim->normalized_text);
            $this->assertSame([$claim->id], array_unique(array_column($results, 'claim_id')));
            $this->assertEqualsCanonicalizing(
                $versions,
                $claim->occurrences()->where('original_text', $text)->pluck('social_post_version_id')->all(),
            );
        } finally {
            foreach ($workers as $worker) {
                $worker->stop();
            }

            File::deleteDirectory($directory);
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
                (string) self::PARTICIPANTS,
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
            timeout: 60,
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
