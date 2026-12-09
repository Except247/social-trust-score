<?php

namespace App\Services\Social\Parsers\Twitter;

use App\Data\Social\SocialPostUrlData;
use App\Domain\Social\Contracts\SocialPostUrlParserInterface;
use App\Domain\Social\Enums\SocialPlatformType;
use InvalidArgumentException;

class TwitterUrlParserService implements SocialPostUrlParserInterface
{
    public function parse(string $url): SocialPostUrlData
    {
        if (! $this->supports($url)) {
            throw new InvalidArgumentException(
                sprintf('Unsupported Twitter post URL: %s', $url),
            );
        }

        $authorIdentifier = $this->extractAuthorIdentifier($url);
        $externalPostId = $this->extractPostId($url);

        if ($externalPostId === null) {
            throw new InvalidArgumentException(
                sprintf('Twitter post ID could not be extracted: %s', $url),
            );
        }

        return new SocialPostUrlData(
            platformType: SocialPlatformType::Twitter,
            originalUrl: $url,
            canonicalUrl: $this->normalizeUrl($url),
            externalPostId: $externalPostId,
            authorIdentifier: $authorIdentifier,
        );
    }

    public function supports(string $url): bool
    {
        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }

        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $host = preg_replace('/^www\./', '', $host) ?? $host;

        $path = (string) parse_url($url, PHP_URL_PATH);

        return in_array($host, ['x.com', 'twitter.com'], true)
            && preg_match('~^/[^/]+/status/\d+/?$~', $path) === 1;
    }

    private function extractAuthorIdentifier(string $url): ?string
    {
        preg_match('~^/([^/]+)/status/~', (string) parse_url($url, PHP_URL_PATH), $matches);

        return isset($matches[1])
            ? '@'.$matches[1]
            : null;
    }

    private function extractPostId(string $url): ?string
    {
        preg_match('~/status/(\d+)~', (string) parse_url($url, PHP_URL_PATH), $matches);

        return $matches[1] ?? null;
    }

    private function normalizeUrl(string $url): string
    {
        $urlWithoutQuery = strtok($url, '?') ?: $url;

        return preg_replace(
            '~://(?:www\.)?twitter\.com~i',
            '://x.com',
            $urlWithoutQuery,
        ) ?? $urlWithoutQuery;
    }
}
