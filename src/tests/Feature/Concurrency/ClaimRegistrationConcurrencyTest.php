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

    public function test_new_subject_race(): void
    {
        $this->race('subjects', 4);
    }

    public function test_same_version_and_claim_race(): void
    {
        $this->race('claim_occurrences', 4);
    }

    public function test_concurrent_registration_creates_one_claim(): void
    {
        $this->race('claims', 32);
    }

    private function race(string $target, int $participants): void
    {
        $this->seed(SocialPlatformSeeder::class);

        $subjectName = 'NVIDIA RTX 6090';
        $text = 'NVIDIA RTX 6090 will have 48 GB of memory.';

        $subject = $target === 'subjects' ? null : Subject::query()->create([
            'name' => $subjectName,
            'normalized_name' => mb_strtolower($subjectName),
        ]);

        $this->assertSame(0, DB::transactionLevel());
        $shared = $target === 'claim_occurrences';
        if ($shared) {
            Claim::create(['subject_id' => $subject->id, 'normalized_text' => $text]);
        }
        $ids = [];
        $directory = sys_get_temp_dir().'/claim-registration-'.bin2hex(random_bytes(16));
        File::makeDirectory($directory, 0700);
        $workers = [];
        $versions = [];

        try {
            for ($i = 1; $i <= $participants; $i++) {
                $ids[] = "worker-$i";
                if (! $shared || $i === 1) {
                    $postId = (string) (100000 + $i);
                    $authorId = (string) (200000 + $i);
                    $post = SocialPostFixture::register($postId, $authorId, $text);
                    $versions[] = $post->versionId;
                }
                $workers[] = $this->makeWorker(
                    "worker-$i", $directory, $postId, $authorId, $post->versionId, $text, $subjectName, $participants, $target,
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

            $this->assertCount($participants, array_unique(array_column($results, 'backend_pid')));
            $this->assertCount($participants, glob($directory.'/*.ready'));
            $this->assertEqualsCanonicalizing($ids, array_column($results, 'participant_id'));
            $this->assertCount($shared ? 0 : 1, array_keys(array_column($results, 'created'), true, true));
            $this->assertCount($shared ? $participants : $participants - 1, array_keys(array_column($results, 'created'), false, true));
            $claim = Claim::query()->sole();
            $stored = Subject::query()->sole();
            $this->assertSame(mb_strtolower($subjectName), $stored->normalized_name);
            $this->assertSame($stored->id, $claim->subject_id);
            $this->assertDatabaseCount('claim_occurrences', count($versions));
            $this->assertSame($text, $claim->normalized_text);
            foreach ($results as $result) {
                $this->assertSame($claim->id, $result['claim_id']);
            }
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
        int $participants,
        string $target,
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
                (string) $participants,
                $target,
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
