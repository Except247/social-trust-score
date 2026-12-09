<?php

namespace App\Domain\Claims\Contracts;

use App\Data\Claims\ClaimEvidenceAnalysisData;
use App\Models\Claim;
use Illuminate\Database\Eloquent\Collection;

interface ClaimEvidenceAnalyzerInterface
{
    /**
     * @param Collection<int, Claim> $evidenceCandidates
     *
     * @return list<ClaimEvidenceAnalysisData>
     */
    public function analyze(
        Claim $claim,
        Collection $evidenceCandidates,
    ): array;
}
