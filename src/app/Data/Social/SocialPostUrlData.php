<?php

namespace App\Data\Social;

use App\Domain\Social\Enums\SocialPlatformType;

final readonly class SocialPostUrlData
{
    public function __construct(
        public SocialPlatformType $platformType,
        public string $originalUrl,
        public string $canonicalUrl,
        public string $externalPostId,
        public ?string $authorIdentifier,
    ) {}
}
