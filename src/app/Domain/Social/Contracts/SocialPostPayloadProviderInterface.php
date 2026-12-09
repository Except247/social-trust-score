<?php

declare(strict_types=1);

namespace App\Domain\Social\Contracts;

use App\Data\Social\RawPostPayloadData;
use App\Domain\Social\Enums\PlatformCode;
use App\Domain\Social\Enums\SocialPayloadProviderMode;
use App\Domain\Social\Enums\SocialPostSourceTransport;

interface SocialPostPayloadProviderInterface
{
    public function mode(): SocialPayloadProviderMode;

    public function transport(): SocialPostSourceTransport;

    public function provide(PlatformCode $platform, string $externalPostId, ?string $sourceUrl = null): RawPostPayloadData;
}
