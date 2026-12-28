<?php

declare(strict_types=1);

namespace App\Services\Social\Claim;

use App\Data\Social\PostAnalysis\SocialClaimExtractedData;
use App\Data\Social\RegisteredSocialPostData;
use App\Domain\Social\Enums\PlatformCode;
use App\Domain\Social\Enums\SocialPlatformType;
use App\Models\Claim;
use App\Models\ClaimOccurrence;
use App\Models\SocialPostVersion;
use App\Models\Subject;
use App\Services\Social\Subject\SubjectRegistrationService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Laravel\Ai\Exceptions\FailoverableException;
use RuntimeException;

final readonly class ClaimRegistrationService
{
    public function __construct(
        private SubjectRegistrationService $subjectRegistrationService,
        private ClaimEmbeddingService $claimEmbeddingService,
        private ClaimSimilaritySearchService $claimSimilaritySearchService,
    ) {}

    /** @throws FailoverableException */
    public function register(
        SocialClaimExtractedData $claimData,
        RegisteredSocialPostData $registeredPost,
    ): Claim {
        $normalizedClaim = trim($claimData->normalizedClaim ?? '');

        if ($normalizedClaim === '') {
            throw new InvalidArgumentException('Normalized claim cannot be empty.');
        }

        $subjectName = $this->subjectRegistrationService->normalizeName($claimData->subject ?? '');
        $exact = $this->validateVersionAndCheckExact($registeredPost, $subjectName, $normalizedClaim);
        $embedding = $exact ? null : $this->claimEmbeddingService->generate($normalizedClaim);

        return DB::transaction(function () use ($claimData, $registeredPost, $normalizedClaim, $subjectName, $embedding): Claim {
            // The version or exact key may have changed while waiting for the provider.
            $hasExactClaim = $embedding === null
                || $this->validateVersionAndCheckExact($registeredPost, $subjectName, $normalizedClaim);
            $subject = $this->subjectRegistrationService->register($claimData->subject);

            if ($hasExactClaim) {
                $claim = $this->byDigest($subject->id, $normalizedClaim)
                    ->where('normalized_text', $normalizedClaim)
                    ->sharedLock()
                    ->first() ?? throw new RuntimeException('Exact claim changed during registration.');
            } else {
                $similar = $this->claimSimilaritySearchService->findSimilar($embedding, $subject->id);
                $claim = $similar === null
                    ? $this->insertOrGetExact($subject->id, $normalizedClaim, $embedding)
                    : $this->resolveSimilar($similar, $normalizedClaim);
            }

            ClaimOccurrence::query()->firstOrCreate(
                [
                    'claim_id' => $claim->id,
                    'social_post_version_id' => $registeredPost->versionId,
                ],
                ['original_text' => $claimData->textClaim],
            );

            return $claim->setRelation('subjectModel', $subject);
        });
    }

    private function resolveSimilar(Claim $similar, string $text): Claim
    {
        if ($similar->normalized_text === $text) {
            return $similar;
        }

        // A different semantic neighbour must not hide an exact match or a hash collision.
        $candidate = $this->byDigest($similar->subject_id, $text)->first();

        if ($candidate !== null && $candidate->normalized_text !== $text) {
            throw new RuntimeException('Claim digest collision.');
        }

        return $candidate ?? $similar;
    }

    /** @param list<float> $embedding */
    private function insertOrGetExact(int $subjectId, string $text, array $embedding): Claim
    {
        $claim = new Claim([
            'subject_id' => $subjectId,
            'normalized_text' => $text,
            'embedding' => $embedding,
        ]);
        $claim->updateTimestamps();

        $inserted = DB::selectOne(<<<'SQL'
            INSERT INTO claims (subject_id, normalized_text, embedding, created_at, updated_at)
            VALUES (?, ?, ?, ?, ?)
            ON CONFLICT (subject_id, digest(normalized_text, 'sha256')) DO NOTHING
            RETURNING id
            SQL, [$subjectId, $text, $claim->getAttributes()['embedding'], $claim->created_at, $claim->updated_at], false);

        if ($inserted !== null) {
            $claim->id = $inserted->id;
            $claim->exists = true;
            $claim->wasRecentlyCreated = true;

            return $claim->syncOriginal();
        }

        // READ COMMITTED gives this separate statement a fresh snapshot after a competing commit.
        return $this->byDigest($subjectId, $text)
            ->where('normalized_text', $text)
            ->first() ?? throw new RuntimeException('Claim conflict without an exact text match.');
    }

    /** @return Builder<Claim> */
    private function byDigest(int|Builder $subjectId, string $text): Builder
    {
        return Claim::query()
            ->where('subject_id', $subjectId)
            ->whereRaw("digest(normalized_text, 'sha256') = digest(?::text, 'sha256')", [$text]);
    }

    private function validateVersionAndCheckExact(
        RegisteredSocialPostData $registeredPost,
        string $subjectName,
        string $text,
    ): bool {
        $postData = $registeredPost->post;
        $platformCode = match ($postData->socialPlatformType) {
            SocialPlatformType::Twitter => PlatformCode::Twitter,
        };

        // A scalar lookup keeps the version check and exact probe in one round trip.
        $subjectId = Subject::query()->select('id')->where('normalized_name', $subjectName);
        $candidate = $this->byDigest($subjectId, $text)->select('normalized_text');
        $version = $registeredPost->matchesVersionText ? SocialPostVersion::query()
            ->useWritePdo()
            ->selectSub($candidate, 'candidate_text')
            ->whereKey($registeredPost->versionId)
            ->where('text', $postData->textContent)
            ->whereHas('post', fn ($query) => $query
                ->where('external_id', $postData->externalPostId)
                ->whereHas('platform', fn ($query) => $query->where('code', $platformCode)))
            ->toBase()->first() : null;

        if ($version === null) {
            throw new InvalidArgumentException('The registered version does not match the analyzed post and text.');
        }

        if ($version->candidate_text !== null && $version->candidate_text !== $text) {
            throw new RuntimeException('Claim digest collision.');
        }

        return $version->candidate_text !== null;
    }
}
