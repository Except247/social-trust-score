<?php

declare(strict_types=1);

namespace App\Data\Social\PostAnalysis\Twitter;

use App\Data\Claims\ClaimAnalysisData;
use App\Data\Social\PostAnalysis\SocialPostAnalysisInterface;

final readonly class TwitterPostAnalysisData implements SocialPostAnalysisInterface
{
    /** @param list<ClaimAnalysisData> $claimList */
    public function __construct(public array $claimList) {}
}
