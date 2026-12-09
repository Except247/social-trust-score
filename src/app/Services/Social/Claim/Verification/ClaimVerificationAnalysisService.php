<?php

declare(strict_types=1);

namespace App\Services\Social\Claim\Verification;

use App\Domain\Claims\Enums\ClaimVerdict;
use App\Models\Claim;
use App\Models\ClaimVerification;
use App\Services\Social\Claim\Evidence\ClaimEvidenceAggregationService;
use App\Services\Social\Claim\Evidence\ClaimEvidenceAnalysisService;
use App\Services\Social\Claim\Evidence\ClaimEvidenceSearchService;
use Throwable;

final readonly class ClaimVerificationAnalysisService
{
    public function __construct(
        private ClaimVerificationService $claimVerificationService,
        private ClaimEvidenceSearchService $claimEvidenceSearchService,
        private ClaimEvidenceAnalysisService $claimEvidenceAnalysisService,
        private ClaimEvidenceAggregationService $claimEvidenceAggregationService,
    ) {}

    public function analyze(
        Claim $claim,
        ClaimVerification $verification,
    ): ClaimVerification {
        $verification = $this->claimVerificationService
            ->markAsProcessing($verification);

        try {
            if ($claim->subjectModel === null) {
                return $this->completeAsUnresolved(
                    $verification,
                );
            }

            $evidenceCandidates = $this->claimEvidenceSearchService->search(
                claim: $claim
            );

            $evidenceAnalysisList = $this->claimEvidenceAnalysisService->analyze(
                claim: $claim,
                evidenceCandidates: $evidenceCandidates,
            );

            $aggregation = $this
                ->claimEvidenceAggregationService
                ->aggregate($evidenceAnalysisList);

            return $this->claimVerificationService->complete(
                verification: $verification,
                verdict: $aggregation->verdict,
            );

        } catch (Throwable $exception) {
            $this->claimVerificationService->fail(
                $verification,
            );

            throw $exception;
        }
    }

    private function completeAsUnresolved(
        ClaimVerification $verification,
    ): ClaimVerification {
        return $this->claimVerificationService->complete(
            verification: $verification,
            verdict: ClaimVerdict::Unresolved,
        );
    }
}
