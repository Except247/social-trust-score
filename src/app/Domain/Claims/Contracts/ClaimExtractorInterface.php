<?php

declare(strict_types=1);

namespace App\Domain\Claims\Contracts;

use App\Data\Social\PostAnalysis\SocialClaimExtractedInterface;

interface ClaimExtractorInterface
{
    public function name(): string;

    public function version(): string;

    /** @return list<SocialClaimExtractedInterface> */
    public function extract(string $text): array;
}
