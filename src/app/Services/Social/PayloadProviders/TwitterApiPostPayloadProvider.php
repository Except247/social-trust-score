<?php

declare(strict_types=1);

namespace App\Services\Social\PayloadProviders;

use App\Data\Social\RawPostPayloadData;
use App\Domain\Social\Contracts\SocialPostPayloadProviderInterface;
use App\Domain\Social\Enums\PlatformCode;
use App\Domain\Social\Enums\SocialPayloadProviderMode;
use App\Domain\Social\Enums\SocialPostPayloadFormat;
use App\Domain\Social\Enums\SocialPostSourceTransport;
use App\Domain\Social\Exceptions\InvalidSocialPostPayload;
use App\Domain\Social\Exceptions\TwitterApi\InvalidTwitterApiResponseException;
use App\Domain\Social\Exceptions\TwitterApi\TwitterApiAuthenticationException;
use App\Domain\Social\Exceptions\TwitterApi\TwitterApiConfigurationException;
use App\Domain\Social\Exceptions\TwitterApi\TwitterApiRateLimitException;
use App\Domain\Social\Exceptions\TwitterApi\TwitterApiTransportException;
use App\Domain\Social\Exceptions\TwitterApi\TwitterPostNotFoundException;
use DateTimeImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use JsonException;

final class TwitterApiPostPayloadProvider implements SocialPostPayloadProviderInterface
{
    private const TWEET_FIELDS = [
        'id', 'text', 'author_id', 'created_at', 'lang', 'entities', 'attachments',
        'referenced_tweets', 'public_metrics', 'conversation_id', 'note_tweet',
    ];

    private const EXPANSIONS = [
        'author_id', 'attachments.media_keys',
    ];

    private const USER_FIELDS = [
        'id', 'name', 'username', 'profile_image_url', 'verified',
    ];

    private const MEDIA_FIELDS = [
        'media_key', 'type', 'url', 'preview_image_url', 'alt_text',
        'width', 'height', 'duration_ms', 'variants',
    ];

    public function __construct(private readonly Factory $http) {}

    public function mode(): SocialPayloadProviderMode
    {
        return SocialPayloadProviderMode::SourceLive;
    }

    public function transport(): SocialPostSourceTransport
    {
        return SocialPostSourceTransport::TwitterApi;
    }

    public function provide(PlatformCode $platform, string $externalPostId, ?string $sourceUrl = null): RawPostPayloadData
    {
        if ($platform !== PlatformCode::Twitter) {
            throw InvalidSocialPostPayload::unsupportedPlatform($platform->value);
        }

        $token = config('services.x.bearer_token');
        if (! is_string($token) || trim($token) === '') {
            throw TwitterApiConfigurationException::missingBearerToken();
        }

        $baseUrl = rtrim((string) config('social.twitter.base_url', 'https://api.x.com/2'), '/');
        $timeout = max(1, (int) config('social.twitter.timeout', 15));
        $connectTimeout = max(1, (int) config('social.twitter.connect_timeout', 5));

        try {
            $response = $this->http
                ->withToken($token)
                ->acceptJson()
                ->withoutRedirecting()
                ->connectTimeout($connectTimeout)
                ->timeout($timeout)
                ->get(sprintf('%s/tweets/%s', $baseUrl, rawurlencode($externalPostId)), [
                    'tweet.fields' => implode(',', self::TWEET_FIELDS),
                    'expansions' => implode(',', self::EXPANSIONS),
                    'user.fields' => implode(',', self::USER_FIELDS),
                    'media.fields' => implode(',', self::MEDIA_FIELDS),
                ]);
        } catch (ConnectionException) {
            throw new TwitterApiTransportException;
        }

        match ($response->status()) {
            401, 403 => throw new TwitterApiAuthenticationException,
            404 => throw new TwitterPostNotFoundException,
            429 => throw new TwitterApiRateLimitException,
            default => null,
        };

        if ($response->serverError()) {
            throw new TwitterApiTransportException;
        }

        if (! $response->successful()) {
            throw new InvalidTwitterApiResponseException;
        }

        try {
            $payload = json_decode($response->body(), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new InvalidTwitterApiResponseException;
        }

        if (! is_array($payload) || ! isset($payload['data']) || ! is_array($payload['data'])) {
            // X can report an unavailable resource inside a successful HTTP response.
            $type = $payload['errors'][0]['type'] ?? null;
            if (is_string($type) && str_ends_with($type, '/resource-not-found')) {
                throw new TwitterPostNotFoundException;
            }

            throw new InvalidTwitterApiResponseException;
        }

        $payloadId = $payload['data']['id'] ?? null;
        if (! is_string($payloadId) || $payloadId !== $externalPostId) {
            throw new InvalidTwitterApiResponseException;
        }

        return new RawPostPayloadData(
            platformCode: PlatformCode::Twitter,
            externalPostId: $externalPostId,
            payload: $payload,
            receivedAt: new DateTimeImmutable,
            collectorVersion: 'twitter-api-v2',
            parserVersion: 'twitter-parser-v1',
            payloadFormat: SocialPostPayloadFormat::TwitterApiV2,
            sourceUrl: $sourceUrl,
        );
    }
}
