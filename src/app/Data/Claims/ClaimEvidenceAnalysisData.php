<?php

declare(strict_types=1);

namespace App\Data\Claims;

use App\Domain\Claims\Enums\ClaimEvidenceRelation;

final readonly class ClaimEvidenceAnalysisData
{
    public function __construct(
        public int $evidenceClaimId,
        public ClaimEvidenceRelation $relation,
        public ?float $confidence = null,
        public ?string $explanation = null,
    ) {}
}
