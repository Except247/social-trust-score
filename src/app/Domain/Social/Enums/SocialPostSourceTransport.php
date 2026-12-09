<?php

declare(strict_types=1);

namespace App\Domain\Social\Enums;

enum SocialPostSourceTransport: string
{
    case Demo = 'demo';
    case TwitterApi = 'twitter_api';
    case TwitterHtml = 'twitter_html';
}
