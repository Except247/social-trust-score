<?php

declare(strict_types=1);

namespace App\Services\Social\Parsers\Twitter;

use App\Data\Social\SocialPostUrlData;
use App\Domain\Social\Contracts\PublicHostResolverInterface;
use App\Domain\Social\Exceptions\TwitterHtml\InvalidTwitterHtmlResponseException;
use App\Domain\Social\Exceptions\TwitterHtml\TwitterHtmlAccessRestrictedException;
use App\Domain\Social\Exceptions\TwitterHtml\TwitterHtmlConfigurationException;
use App\Domain\Social\Exceptions\TwitterHtml\TwitterHtmlPostNotFoundException;
use App\Domain\Social\Exceptions\TwitterHtml\TwitterHtmlRateLimitException;
use App\Domain\Social\Exceptions\TwitterHtml\TwitterHtmlResponseTooLargeException;
use App\Domain\Social\Exceptions\TwitterHtml\TwitterHtmlTransportException;
use App\Domain\Social\Exceptions\TwitterHtml\UnsupportedTwitterHtmlRedirectException;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Response;
use InvalidArgumentException;

final readonly class TwitterPostHtmlLoader
{
    private const MAX_REDIRECTS = 3;

    public function __construct(
        private Factory $http,
        private TwitterUrlParserService $urlParser,
        private PublicHostResolverInterface $hostResolver,
    ) {}

    public function load(SocialPostUrlData $post): string
    {
        $maxBytes = (int) config('social.twitter_html.max_response_bytes', 2_097_152);
        if ($maxBytes < 1024) {
            throw new TwitterHtmlConfigurationException;
        }

        $url = preg_replace('~^http://~i', 'https://', $post->canonicalUrl) ?? $post->canonicalUrl;
        $url = explode('#', $url, 2)[0];

        if (! $this->matchesPost($url, $post->externalPostId)) {
            throw new InvalidTwitterHtmlResponseException;
        }

        for ($redirects = 0; ; $redirects++) {
            $host = strtolower((string) parse_url($url, PHP_URL_HOST));
            if (! $this->hostResolver->resolvesOnlyToPublicAddresses($host)) {
                throw new TwitterHtmlTransportException;
            }

            $response = $this->request($url);
            if (! $response->redirect()) {
                break;
            }

            if ($redirects === self::MAX_REDIRECTS) {
                throw new UnsupportedTwitterHtmlRedirectException;
            }

            $url = $this->redirectUrl($url, $response->header('Location'), $post->externalPostId);
        }

        if (! $response->successful()) {
            throw match ($response->status()) {
                404, 410 => new TwitterHtmlPostNotFoundException,
                429 => new TwitterHtmlRateLimitException,
                default => new TwitterHtmlTransportException,
            };
        }

        $contentType = strtolower(trim(explode(';', $response->header('Content-Type'), 2)[0]));
        if (! in_array($contentType, ['text/html', 'application/xhtml+xml'], true)) {
            throw new InvalidTwitterHtmlResponseException;
        }

        $html = $response->body();
        if (strlen($html) > $maxBytes) {
            throw new TwitterHtmlResponseTooLargeException;
        }
        if (trim($html) === '') {
            throw new InvalidTwitterHtmlResponseException;
        }

        return $html;
    }

    private function request(string $url): Response
    {
        try {
            return $this->http
                ->withHeaders([
                    'User-Agent' => 'Mozilla/5.0',
                    'Accept' => 'text/html,application/xhtml+xml',
                    'Accept-Language' => 'en-US,en;q=0.9',
                ])
                ->connectTimeout(10)
                ->timeout(20)
                ->withOptions(['allow_redirects' => false])
                ->get($url);
        } catch (ConnectionException) {
            throw new TwitterHtmlTransportException;
        }
    }

    private function redirectUrl(string $url, string $location, string $postId): string
    {
        if (trim($location) === '') {
            throw new UnsupportedTwitterHtmlRedirectException;
        }

        try {
            $target = (string) UriResolver::resolve(new Uri($url), new Uri($location))->withFragment('');
        } catch (InvalidArgumentException) {
            throw new UnsupportedTwitterHtmlRedirectException;
        }

        if (! $this->hasAllowedOrigin($target)) {
            throw new UnsupportedTwitterHtmlRedirectException;
        }
        if (parse_url($target, PHP_URL_PATH) === '/i/flow/login') {
            throw new TwitterHtmlAccessRestrictedException;
        }
        if (! $this->matchesPost($target, $postId)) {
            throw new UnsupportedTwitterHtmlRedirectException;
        }

        return $target;
    }

    private function matchesPost(string $url, string $postId): bool
    {
        return $this->hasAllowedOrigin($url)
            && $this->urlParser->supports($url)
            && $this->urlParser->parse($url)->externalPostId === $postId;
    }

    private function hasAllowedOrigin(string $url): bool
    {
        $parts = parse_url($url);

        return is_array($parts)
            && strtolower($parts['scheme'] ?? '') === 'https'
            && ! isset($parts['user'])
            && ! isset($parts['pass'])
            && ! isset($parts['port'])
            && in_array(strtolower($parts['host'] ?? ''), ['x.com', 'www.x.com', 'twitter.com', 'www.twitter.com'], true);
    }
}
