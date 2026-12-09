<?php

namespace App\Services\Social\Claim\Evidence;

use App\Data\Claims\ClaimEvidenceAnalysisData;
use App\Domain\Claims\Contracts\ClaimEvidenceAnalyzerInterface;
use App\Models\Claim;
use Illuminate\Database\Eloquent\Collection;
use InvalidArgumentException;

final readonly class ClaimEvidenceAnalysisService
{
    public function __construct(
        private ClaimEvidenceAnalyzerInterface $analyzer,
    ) {}

    /**
     * @param Collection<int, Claim> $evidenceCandidates
     *
     * @return list<ClaimEvidenceAnalysisData>
     */
    public function analyze(
        Claim $claim,
        Collection $evidenceCandidates,
    ): array {
        if ($evidenceCandidates->isEmpty()) {
            return [];
        }

        $this->validateClaim($claim);
        $this->validateEvidenceCandidates($evidenceCandidates);

        return $this->analyzer->analyze(
            claim: $claim,
            evidenceCandidates: $evidenceCandidates,
        );
    }

    private function validateClaim(Claim $claim): void
    {
        if (trim($claim->normalized_text) === '') {
            throw new InvalidArgumentException(
                'Claim normalized text cannot be empty.',
            );
        }
    }

    /**
     * @param Collection<int, Claim> $evidenceCandidates
     */
    private function validateEvidenceCandidates(
        Collection $evidenceCandidates,
    ): void {
        foreach ($evidenceCandidates as $evidenceCandidate) {
            if (trim($evidenceCandidate->normalized_text) === '') {
                throw new InvalidArgumentException(
                    "Evidence candidate [{$evidenceCandidate->id}] normalized text cannot be empty.",
                );
            }
        }
    }
}
