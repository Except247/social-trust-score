<?php

namespace App\Data\Social\PostAnalysis;

class SocialClaimExtractedData implements SocialClaimExtractedInterface
{
    public function __construct(
        public string $textClaim,
        public ?string $normalizedClaim = null,
        public ?string $subject = null,
    ){}
}
