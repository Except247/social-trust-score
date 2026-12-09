<?php

namespace App\Data\Claims;

use App\Data\Subject\SubjectData;

final readonly class ClaimAnalysisData
{
    public function __construct(
        public int $id,
        public string $textClaim,
        public string $normalizedClaim,
        public ?SubjectData $subject,
        public ClaimVerificationData $verification,
    ) {}
}
