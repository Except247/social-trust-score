<?php

declare(strict_types=1);

namespace App\Data\Claims;

use App\Domain\Claims\Enums\ClaimEvidenceAggregationReason;
use App\Domain\Claims\Enums\ClaimVerdict;

final readonly class ClaimEvidenceAggregationData
{
    public function __construct(
        public ClaimVerdict $verdict,
        public ClaimEvidenceAggregationReason $reason,
    ) {}
}
