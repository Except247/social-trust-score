<?php

declare(strict_types=1);

namespace App\Application\Social;

use App\Data\Claims\ClaimAnalysisData;
use App\Data\Claims\ClaimVerificationData;
use App\Data\Social\PostAnalysis\Twitter\TwitterPostAnalysisData;
use App\Data\Social\RegisteredSocialPostData;
use App\Data\Social\SocialPostData;
use App\Data\Subject\SubjectData;
use App\Domain\Claims\Contracts\ClaimExtractorInterface;
use App\Services\Social\Claim\ClaimRegistrationService;
use App\Services\Social\Claim\Verification\ClaimVerificationAnalysisService;
use App\Services\Social\Claim\Verification\ClaimVerificationService;
use Laravel\Ai\Exceptions\FailoverableException;

final readonly class AnalyzeSocialPostService
{
    public function __construct(
        private ClaimExtractorInterface $claimExtractor,
        private ClaimRegistrationService $claimRegistrationService,
        private ClaimVerificationService $claimVerificationService,
        private ClaimVerificationAnalysisService $claimVerificationAnalysisService,
    ) {}

    /**
     * @throws FailoverableException
     */
    public function execute(RegisteredSocialPostData $registeredPost): SocialPostData
    {
        $postData = $registeredPost->post;
        $claimList = $registeredPost->matchesVersionText
            ? $this->claimExtractor->extract($postData->textContent)
            : [];

        $claimAnalysisList = [];

        foreach ($claimList as $claimData) {
            $claim = $this->claimRegistrationService->register(
                claimData: $claimData,
                registeredPost: $registeredPost,
            );

            $verification = $this->claimVerificationService->getOrStart(
                $claim,
            );

            $verification = $this->claimVerificationAnalysisService->analyze(
                claim: $claim,
                verification: $verification,
            );

            $subject = $claim->subjectModel;

            $subjectData = $subject !== null
                ? new SubjectData(
                    id: $subject->id,
                    name: $subject->name,
                    officialSources: [],
                )
                : null;

            $verificationData = new ClaimVerificationData(
                id: $verification->id,
                status: $verification->status,
                verdict: $verification->verdict,
                confidence: $verification->confidence,
                checkedAt: $verification->checked_at,
            );

            $claimAnalysisList[] = new ClaimAnalysisData(
                id: $claim->id,
                textClaim: $claimData->textClaim,
                normalizedClaim: $claim->normalized_text,
                subject: $subjectData,
                verification: $verificationData,
            );
        }

        return $postData->withAnalysis(new TwitterPostAnalysisData($claimAnalysisList));
    }
}
