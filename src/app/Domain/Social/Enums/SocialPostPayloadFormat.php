<?php

declare(strict_types=1);

namespace App\Domain\Social\Enums;

enum SocialPostPayloadFormat: string
{
    case TwitterApiV2 = 'twitter_api_v2';
    case DemoTwitterApiV2 = 'demo_twitter_api_v2';
    case TwitterHtml = 'twitter_html_v1';
}
