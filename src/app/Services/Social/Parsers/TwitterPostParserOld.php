<?php

declare(strict_types=1);

namespace App\Services\Social\Parsers;

use App\Data\Social\NormalizedMediaData;
use App\Data\Social\NormalizedPostData;
use App\Data\Social\NormalizedPostEntitiesData;
use App\Data\Social\NormalizedPostMetricsData;
use App\Data\Social\RawPostPayloadData;
use App\Domain\Social\Enums\MediaType;
use App\Domain\Social\Enums\PlatformCode;
use App\Domain\Social\Enums\PostAvailabilityStatus;
use App\Domain\Social\Exceptions\InvalidSocialPostPayload;
use DateTimeImmutable;
use Exception;

final class TwitterPostParserOld
{
    public function supports(PlatformCode $platform): bool
    {
        return $platform === PlatformCode::Twitter;
    }

    public function parse(RawPostPayloadData $rawPost): NormalizedPostData
    {
        if (! $this->supports($rawPost->platformCode)) {
            throw InvalidSocialPostPayload::unsupportedPlatform($rawPost->platformCode->value);
        }

        $post = $this->requiredArray($rawPost->payload, 'data');
        $postId = $this->requiredString($post, 'id', 'data.id');

        if ($postId !== $rawPost->externalPostId) {
            throw InvalidSocialPostPayload::identifierMismatch($postId, $rawPost->externalPostId);
        }

        $authorId = $this->requiredString($post, 'author_id', 'data.author_id');
        $text = $this->requiredString($post, 'text', 'data.text', allowEmpty: true);
        $users = $this->indexedIncludes($rawPost->payload, 'users', 'id');
        $tweets = $this->indexedIncludes($rawPost->payload, 'tweets', 'id');
        $author = $users[$authorId] ?? [];
        $username = $this->normalizePrefixedString($author['username'] ?? null, '@');
        $entities = $this->extractEntities($post);
        $metrics = $this->extractMetrics($post);
        $relations = $this->extractRelations($post, $tweets, $users);
        $media = $this->extractMedia($post, $rawPost->payload);
        $avatarUrl = $this->nullableString($author['profile_image_url'] ?? null);
        $verified = is_bool($author['verified'] ?? null) ? $author['verified'] : null;

        $accountMetadata = array_filter([
            'avatar_url' => $avatarUrl,
            'verified' => $verified,
        ], static fn (mixed $value): bool => $value !== null);

        $normalizedMetadata = [
            'entities' => $entities->toArray(),
            'metrics' => $metrics->toArray(),
            'relations' => $relations,
        ];

        foreach (['conversation_id', 'possibly_sensitive'] as $metadataField) {
            if (array_key_exists($metadataField, $post)) {
                $normalizedMetadata[$metadataField] = $post[$metadataField];
            }
        }

        return new NormalizedPostData(
            platformCode: PlatformCode::Twitter,
            externalPostId: $postId,
            accountExternalId: $authorId,
            accountHandle: $username,
            accountDisplayName: $this->nullableString($author['name'] ?? null),
            accountProfileUrl: $username === null ? null : sprintf('https://x.com/%s', $username),
            accountIsOfficial: null,
            accountMetadata: $accountMetadata === [] ? null : $accountMetadata,
            canonicalUrl: $this->postUrl($postId, $username),
            text: $text,
            language: $this->nullableString($post['lang'] ?? null),
            publishedAt: $this->extractPublishedAt($post),
            replyToExternalPostId: $relations['reply']['post_id'],
            quotedExternalPostId: $relations['quote']['post_id'],
            repostedExternalPostId: $relations['repost']['post_id'],
            availabilityStatus: PostAvailabilityStatus::Active,
            normalizedMetadata: $normalizedMetadata,
            media: $media,
            accountAvatarUrl: $avatarUrl,
            accountIsVerified: $verified,
            entities: $entities,
            metrics: $metrics,
            replyToAuthorExternalId: $relations['reply']['author_id'],
            replyToUrl: $relations['reply']['url'],
            quotedPostUrl: $relations['quote']['url'],
            repostedPostUrl: $relations['repost']['url'],
        );
    }

    /** @param array<string, mixed> $post */
    private function extractEntities(array $post): NormalizedPostEntitiesData
    {
        $entities = is_array($post['entities'] ?? null) ? $post['entities'] : [];

        $links = [];
        foreach ($this->arrayItems($entities['urls'] ?? null) as $url) {
            $value = $this->nullableString($url['expanded_url'] ?? $url['url'] ?? null);
            if ($value !== null) {
                $links[] = $value;
            }
        }

        $hashtags = [];
        foreach ($this->arrayItems($entities['hashtags'] ?? null) as $hashtag) {
            $value = $this->normalizePrefixedString($hashtag['tag'] ?? null, '#');
            if ($value !== null) {
                $hashtags[] = $value;
            }
        }

        $mentions = [];
        foreach ($this->arrayItems($entities['mentions'] ?? null) as $mention) {
            $value = $this->normalizePrefixedString($mention['username'] ?? null, '@');
            if ($value !== null && preg_match('/^[A-Za-z0-9_]{1,15}$/', $value) === 1) {
                $mentions[] = $value;
            }
        }

        return new NormalizedPostEntitiesData(
            links: $this->uniqueStable($links),
            hashtags: $this->uniqueStable($hashtags),
            mentions: $this->uniqueStable($mentions),
        );
    }

    /** @param array<string, mixed> $post */
    private function extractMetrics(array $post): NormalizedPostMetricsData
    {
        $metrics = is_array($post['public_metrics'] ?? null) ? $post['public_metrics'] : [];

        return new NormalizedPostMetricsData(
            replies: $this->nullableInt($metrics, 'reply_count'),
            reposts: $this->nullableInt($metrics, 'retweet_count'),
            quotes: $this->nullableInt($metrics, 'quote_count'),
            likes: $this->nullableInt($metrics, 'like_count'),
            bookmarks: $this->nullableInt($metrics, 'bookmark_count'),
            views: $this->nullableInt($metrics, 'impression_count'),
        );
    }

    /**
     * @param  array<string, mixed>  $post
     * @param  array<string, array<string, mixed>>  $tweets
     * @param  array<string, array<string, mixed>>  $users
     * @return array<string, array{post_id: string|null, author_id: string|null, url: string|null}>
     */
    private function extractRelations(array $post, array $tweets, array $users): array
    {
        $relationIds = ['reply' => null, 'quote' => null, 'repost' => null];
        $typeMap = ['replied_to' => 'reply', 'quoted' => 'quote', 'retweeted' => 'repost'];

        foreach ($this->arrayItems($post['referenced_tweets'] ?? null) as $reference) {
            $type = $this->nullableString($reference['type'] ?? null);
            $id = $this->nullableString($reference['id'] ?? null);
            if ($type !== null && $id !== null && isset($typeMap[$type]) && $relationIds[$typeMap[$type]] === null) {
                $relationIds[$typeMap[$type]] = $id;
            }
        }

        $replyAuthorId = $this->nullableString($post['in_reply_to_user_id'] ?? null);

        return [
            'reply' => [
                'post_id' => $relationIds['reply'],
                'author_id' => $replyAuthorId,
                'url' => $this->relatedPostUrl($relationIds['reply'], $replyAuthorId, $tweets, $users),
            ],
            'quote' => [
                'post_id' => $relationIds['quote'],
                'author_id' => $this->relatedAuthorId($relationIds['quote'], $tweets),
                'url' => $this->relatedPostUrl($relationIds['quote'], null, $tweets, $users),
            ],
            'repost' => [
                'post_id' => $relationIds['repost'],
                'author_id' => $this->relatedAuthorId($relationIds['repost'], $tweets),
                'url' => $this->relatedPostUrl($relationIds['repost'], null, $tweets, $users),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $post
     * @param  array<string, mixed>  $payload
     * @return list<NormalizedMediaData>
     */
    private function extractMedia(array $post, array $payload): array
    {
        $attachments = is_array($post['attachments'] ?? null) ? $post['attachments'] : [];
        $mediaKeys = is_array($attachments['media_keys'] ?? null) ? $attachments['media_keys'] : [];
        $indexedMedia = $this->indexedIncludes($payload, 'media', 'media_key');
        $result = [];

        foreach ($mediaKeys as $position => $mediaKey) {
            if (! is_string($mediaKey) || ! isset($indexedMedia[$mediaKey])) {
                continue;
            }

            $item = $indexedMedia[$mediaKey];
            $previewUrl = $this->nullableString($item['preview_image_url'] ?? null);
            $altText = $this->nullableString($item['alt_text'] ?? null);

            $result[] = new NormalizedMediaData(
                externalMediaId: $mediaKey,
                type: $this->mediaType($item['type'] ?? null),
                sourceUrl: $this->nullableString($item['url'] ?? null),
                mimeType: $this->nullableString($item['mime_type'] ?? null),
                width: $this->nullableIntegerValue($item['width'] ?? null),
                height: $this->nullableIntegerValue($item['height'] ?? null),
                durationMs: $this->nullableIntegerValue($item['duration_ms'] ?? null),
                metadata: array_filter([
                    'preview_url' => $previewUrl,
                    'alt_text' => $altText,
                ], static fn (mixed $value): bool => $value !== null) ?: null,
                position: $position,
                previewUrl: $previewUrl,
                altText: $altText,
            );
        }

        return $result;
    }

    /** @param array<string, mixed> $post */
    private function extractPublishedAt(array $post): ?DateTimeImmutable
    {
        if (! array_key_exists('created_at', $post) || $post['created_at'] === null || $post['created_at'] === '') {
            return null;
        }

        if (! is_string($post['created_at'])) {
            throw InvalidSocialPostPayload::invalidType('data.created_at', 'a valid date string');
        }

        try {
            return new DateTimeImmutable($post['created_at']);
        } catch (Exception) {
            throw InvalidSocialPostPayload::invalidType('data.created_at', 'a valid date string');
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, array<string, mixed>>
     */
    private function indexedIncludes(array $payload, string $collection, string $key): array
    {
        $includes = is_array($payload['includes'] ?? null) ? $payload['includes'] : [];
        $indexed = [];

        foreach ($this->arrayItems($includes[$collection] ?? null) as $item) {
            $identifier = $this->nullableString($item[$key] ?? null);
            if ($identifier !== null) {
                $indexed[$identifier] = $item;
            }
        }

        return $indexed;
    }

    /** @param array<string, mixed> $value @return array<string, mixed> */
    private function requiredArray(array $value, string $key): array
    {
        if (! array_key_exists($key, $value)) {
            throw InvalidSocialPostPayload::missing($key);
        }

        if (! is_array($value[$key]) || array_is_list($value[$key])) {
            throw InvalidSocialPostPayload::invalidType($key, 'an object');
        }

        return $value[$key];
    }

    /** @param array<string, mixed> $value */
    private function requiredString(array $value, string $key, string $path, bool $allowEmpty = false): string
    {
        if (! array_key_exists($key, $value)) {
            throw InvalidSocialPostPayload::missing($path);
        }

        if (! is_string($value[$key])) {
            throw InvalidSocialPostPayload::invalidType($path, 'a string');
        }

        $normalized = trim($value[$key]);
        if (! $allowEmpty && $normalized === '') {
            throw InvalidSocialPostPayload::missing($path);
        }

        return $allowEmpty ? $value[$key] : $normalized;
    }

    /** @return list<array<string, mixed>> */
    private function arrayItems(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        return array_values(array_filter($value, 'is_array'));
    }

    private function nullableString(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }

    private function normalizePrefixedString(mixed $value, string $prefix): ?string
    {
        $value = $this->nullableString($value);
        if ($value === null) {
            return null;
        }

        $value = ltrim($value, $prefix);

        return $value === '' ? null : $value;
    }

    /** @param array<string, mixed> $values */
    private function nullableInt(array $values, string $key): ?int
    {
        return array_key_exists($key, $values) ? $this->nullableIntegerValue($values[$key]) : null;
    }

    private function nullableIntegerValue(mixed $value): ?int
    {
        return is_int($value) ? $value : null;
    }

    /** @param list<string> $values @return list<string> */
    private function uniqueStable(array $values): array
    {
        return array_values(array_unique($values, SORT_STRING));
    }

    private function mediaType(mixed $type): MediaType
    {
        return match ($type) {
            'photo' => MediaType::Image,
            'video' => MediaType::Video,
            'animated_gif' => MediaType::AnimatedGif,
            'audio' => MediaType::Audio,
            default => MediaType::Unknown,
        };
    }

    private function postUrl(string $postId, ?string $username): string
    {
        return $username === null
            ? sprintf('https://x.com/i/web/status/%s', $postId)
            : sprintf('https://x.com/%s/status/%s', $username, $postId);
    }

    /**
     * @param  array<string, array<string, mixed>>  $tweets
     * @param  array<string, array<string, mixed>>  $users
     */
    private function relatedPostUrl(?string $postId, ?string $knownAuthorId, array $tweets, array $users): ?string
    {
        if ($postId === null) {
            return null;
        }

        $authorId = $knownAuthorId ?? $this->relatedAuthorId($postId, $tweets);
        $username = $authorId === null ? null : $this->normalizePrefixedString($users[$authorId]['username'] ?? null, '@');

        return $this->postUrl($postId, $username);
    }

    /** @param array<string, array<string, mixed>> $tweets */
    private function relatedAuthorId(?string $postId, array $tweets): ?string
    {
        return $postId === null ? null : $this->nullableString($tweets[$postId]['author_id'] ?? null);
    }
}
