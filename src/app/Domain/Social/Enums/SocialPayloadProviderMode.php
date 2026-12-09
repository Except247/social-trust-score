<?php

declare(strict_types=1);

namespace App\Domain\Social\Enums;

enum SocialPayloadProviderMode: string
{
    case SourceLive = 'source_live';
}
