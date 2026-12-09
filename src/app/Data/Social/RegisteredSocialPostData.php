<?php

declare(strict_types=1);

namespace App\Data\Social;

final readonly class RegisteredSocialPostData
{
    public function __construct(
        public SocialPostData $post,
        public int $versionId,
        public bool $matchesVersionText,
    ) {}
}
