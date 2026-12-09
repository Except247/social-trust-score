<?php

declare(strict_types=1);

namespace App\Services\Social\Claim\Evidence;

use App\Data\Claims\ClaimEvidenceAggregationData;
use App\Data\Claims\ClaimEvidenceAnalysisData;
use App\Domain\Claims\Enums\ClaimEvidenceAggregationReason;
use App\Domain\Claims\Enums\ClaimEvidenceRelation;
use App\Domain\Claims\Enums\ClaimVerdict;

final readonly class ClaimEvidenceAggregationService
{
    /**
     * @param list<ClaimEvidenceAnalysisData> $analysisList
     */
    public function aggregate(
        array $analysisList,
    ): ClaimEvidenceAggregationData {
        if ($analysisList === []) {
            return new ClaimEvidenceAggregationData(
                verdict: ClaimVerdict::Unresolved,
                reason: ClaimEvidenceAggregationReason::NoEvidence,
            );
        }

        $hasSupport = false;
        $hasContradiction = false;

        foreach ($analysisList as $analysis) {
            match ($analysis->relation) {
                ClaimEvidenceRelation::Supports =>
                $hasSupport = true,

                ClaimEvidenceRelation::Contradicts =>
                $hasContradiction = true,

                ClaimEvidenceRelation::Insufficient =>
                null,
            };
        }

        return match (true) {
            $hasSupport && $hasContradiction =>
            new ClaimEvidenceAggregationData(
                verdict: ClaimVerdict::Unresolved,
                reason: ClaimEvidenceAggregationReason::ConflictingEvidence,
            ),

            $hasSupport =>
            new ClaimEvidenceAggregationData(
                verdict: ClaimVerdict::Confirmed,
                reason: ClaimEvidenceAggregationReason::SupportingEvidence,
            ),

            $hasContradiction =>
            new ClaimEvidenceAggregationData(
                verdict: ClaimVerdict::Refuted,
                reason: ClaimEvidenceAggregationReason::ContradictingEvidence,
            ),

            default =>
            new ClaimEvidenceAggregationData(
                verdict: ClaimVerdict::Unresolved,
                reason: ClaimEvidenceAggregationReason::InsufficientEvidence,
            ),
        };
    }
}
