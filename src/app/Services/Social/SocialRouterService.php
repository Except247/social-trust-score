<?php

namespace App\Services\Social;

use App\Domain\Social\Enums\SocialPlatformType;
use App\Domain\Social\Exceptions\UnsupportedSocialSourceUrl;

class SocialRouterService
{
    public function detect(string $url): SocialPlatformType
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $host = preg_replace('/^www\./', '', $host) ?? $host;
        $path = (string) parse_url($url, PHP_URL_PATH);

        if (in_array($host, ['x.com', 'twitter.com'], true)
            && preg_match('~^/[^/]+/status/\d+/?$~', $path) === 1) {
            return SocialPlatformType::Twitter;
        }

        throw UnsupportedSocialSourceUrl::forUrl($url);
    }
}
