<?php

declare(strict_types=1);

use App\Data\Social\PostAnalysis\SocialClaimExtractedData;
use App\Data\Social\RegisteredSocialPostData;
use App\Services\Social\Claim\ClaimRegistrationService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Laravel\Ai\Embeddings;
use Tests\Support\Concurrency\FileBarrier;
use Tests\Support\Fixtures\SocialPostFixture;
use Tests\Support\TestingEnvironmentGuard;

$basePath = dirname(__DIR__, 3);

require $basePath . '/vendor/autoload.php';

try {
    if ($argc !== 10) {
        throw new InvalidArgumentException(
            'Invalid worker arguments.',
        );
    }

    [
        ,
        $participantId,
        $barrierDirectory,
        $postId,
        $authorId,
        $versionId,
        $text,
        $subject,
        $participants,
        $target,
    ] = $argv;

    if (getenv('APP_ENV') !== 'testing') {
        throw new RuntimeException(
            'Worker requires testing environment.',
        );
    }

    $app = require $basePath . '/bootstrap/app.php';

    $app->make(Kernel::class)->bootstrap();

    TestingEnvironmentGuard::ensureSafe($app);

    $backendPid = DB::selectOne(
        'SELECT pg_backend_pid() AS pid',
    )->pid;

    $embedding = array_fill(0, 1536, 0.0);
    $embedding[0] = 1.0;

    Embeddings::fake([[$embedding]])
        ->preventStrayEmbeddings();

    $postData = SocialPostFixture::make(
        postId: $postId,
        authorId: $authorId,
        text: $text,
    );

    $registeredPost = new RegisteredSocialPostData(
        post: $postData,
        versionId: (int) $versionId,
        matchesVersionText: true,
    );

    $claimData = new SocialClaimExtractedData(
        textClaim: $text,
        normalizedClaim: $text,
        subject: $subject,
    );

    $barrier = new FileBarrier($barrierDirectory, (int) $participants, 30);
    DB::statement("SET lock_timeout = '10s'");
    $pattern = '/^\s*insert\s+into\s+"?'.preg_quote($target, '/').'"?[\s(]/i';
    DB::connection()->beforeExecuting(static function (string $sql) use ($barrier, $participantId, $pattern): void {
        if (preg_match($pattern, $sql)) {
            $barrier->await($participantId);
        }
    });

    $claim = $app->make(ClaimRegistrationService::class)
        ->register($claimData, $registeredPost);

    fwrite(STDOUT, json_encode([
            'participant_id' => $participantId,
            'claim_id' => $claim->id,
            'created' => $claim->wasRecentlyCreated,
            'backend_pid' => $backendPid,
        ], JSON_THROW_ON_ERROR) . PHP_EOL);

    exit(0);
} catch (Throwable $exception) {
    fwrite(STDERR, (string) $exception . PHP_EOL);

    exit(1);
}
