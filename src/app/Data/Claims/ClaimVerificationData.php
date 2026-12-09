<?php

namespace App\Data\Claims;

use App\Domain\Claims\Enums\ClaimVerdict;
use App\Domain\Claims\Enums\ClaimVerificationStatus;
use Carbon\CarbonInterface;

final readonly class ClaimVerificationData
{
    public function __construct(
        public int $id,
        public ClaimVerificationStatus $status,
        public ?ClaimVerdict $verdict,
        public ?float $confidence,
        public ?CarbonInterface $checkedAt = null,
    ) {}
}
