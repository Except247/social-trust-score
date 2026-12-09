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
use App\Services\Social\Subject\SubjectRegistrationService;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Laravel\Ai\Exceptions\FailoverableException;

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

        $this->assertVersionMatchesPost($registeredPost);

        $embedding = $this->claimEmbeddingService->generate($normalizedClaim);

        return DB::transaction(function () use ($claimData, $registeredPost, $normalizedClaim, $embedding): Claim {
            $subject = $this->subjectRegistrationService->register($claimData->subject);

            $claim = $this->claimSimilaritySearchService->findSimilar(
                embedding: $embedding,
                subjectId: $subject->id,
            ) ?? Claim::query()->create([
                'normalized_text' => $normalizedClaim,
                'subject_id' => $subject->id,
                'embedding' => $embedding,
            ]);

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

    private function assertVersionMatchesPost(RegisteredSocialPostData $registeredPost): void
    {
        $postData = $registeredPost->post;
        $platformCode = match ($postData->socialPlatformType) {
            SocialPlatformType::Twitter => PlatformCode::Twitter,
        };

        $matches = $registeredPost->matchesVersionText && SocialPostVersion::query()
            ->whereKey($registeredPost->versionId)
            ->where('text', $postData->textContent)
            ->whereHas('post', fn ($query) => $query
                ->where('external_id', $postData->externalPostId)
                ->whereHas('platform', fn ($query) => $query->where('code', $platformCode)))
            ->exists();

        if (! $matches) {
            throw new InvalidArgumentException('The registered version does not match the analyzed post and text.');
        }
    }
}
