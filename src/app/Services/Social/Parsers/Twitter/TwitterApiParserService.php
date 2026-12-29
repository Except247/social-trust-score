<?php

declare(strict_types=1);

namespace App\Services\Social\Parsers\Twitter;

use App\Data\Social\ParsedData\Twitter\TwitterAuthorData;
use App\Data\Social\ParsedData\Twitter\TwitterContentPostData;
use App\Data\Social\ParsedData\Twitter\TwitterMediaData;
use App\Data\Social\ParsedData\Twitter\TwitterPostMetricsData;
use App\Data\Social\SocialPostUrlData;
use App\Domain\Social\Enums\PlatformCode;
use App\Domain\Social\Exceptions\TwitterApi\InvalidTwitterApiResponseException;
use App\Services\Social\PayloadProviders\TwitterApiPostPayloadProvider;
use DateMalformedStringException;
use DateTimeImmutable;

final readonly class TwitterApiParserService
{
    public function __construct(private TwitterApiPostPayloadProvider $provider) {}

    public function parse(SocialPostUrlData $url): TwitterContentPostData
    {
        $raw = $this->provider->provide(PlatformCode::Twitter, $url->externalPostId, $url->canonicalUrl);
        $post = $raw->payload['data'];
        $includes = $raw->payload['includes'] ?? null;
        $note = $post['note_tweet'] ?? [];
        $metrics = $post['public_metrics'] ?? [];
        if (! is_array($includes) || ! is_array($note) || ! is_array($metrics)) {
            throw new InvalidTwitterApiResponseException;
        }

        $entities = $note['entities'] ?? $post['entities'] ?? [];
        if (! is_array($entities)) {
            throw new InvalidTwitterApiResponseException;
        }

        $relations = [];
        foreach ($this->items($post, 'referenced_tweets') as $reference) {
            $type = $this->required($reference['type'] ?? null);
            $relations[$type] = $this->id($reference['id'] ?? null);
        }

        $attachments = array_key_exists('attachments', $post) ? $post['attachments'] : [];
        if (! is_array($attachments)) {
            throw new InvalidTwitterApiResponseException;
        }
        $keys = $this->items($attachments, 'media_keys');
        $media = $this->media($keys, $includes);

        return new TwitterContentPostData(
            textContent: $this->required($note['text'] ?? $post['text'] ?? null),
            author: $this->author($this->id($post['author_id'] ?? null), $includes),
            media: $media,
            metrics: new TwitterPostMetricsData(
                replies: $this->number($metrics, 'reply_count'),
                reposts: $this->number($metrics, 'retweet_count'),
                quotes: $this->number($metrics, 'quote_count'),
                likes: $this->number($metrics, 'like_count'),
                bookmarks: $this->number($metrics, 'bookmark_count'),
                views: $this->number($metrics, 'impression_count'),
            ),
            publishDate: $this->date($post['created_at'] ?? null),
            language: isset($post['lang']) ? $this->required($post['lang']) : null,
            hashtags: $this->entities($entities, 'hashtags', 'tag'),
            mentions: $this->entities($entities, 'mentions', 'username'),
            links: $this->entities($entities, 'urls', 'expanded_url'),
            isReply: isset($relations['replied_to']),
            isQuotePost: isset($relations['quoted']),
            quotedPostId: $relations['quoted'] ?? null,
            conversationId: isset($post['conversation_id']) ? $this->id($post['conversation_id']) : null,
            hasCompleteMedia: count($media) === count($keys) && empty($raw->payload['errors']),
        );
    }

    private function author(string $id, array $includes): TwitterAuthorData
    {
        foreach ($this->items($includes, 'users') as $user) {
            if (($user['id'] ?? null) !== $id) {
                continue;
            }

            $username = $this->required($user['username'] ?? null);
            if (! preg_match('/^[a-zA-Z0-9_]{1,15}$/D', $username)) {
                throw new InvalidTwitterApiResponseException;
            }

            return new TwitterAuthorData(
                externalId: $id,
                username: $username,
                handle: '@'.$username,
                displayName: $this->required($user['name'] ?? null),
                profileUrl: 'https://x.com/'.$username,
                websiteUrl: null,
                description: null,
                location: null,
                avatarUrl: $this->url($user['profile_image_url'] ?? null),
                bannerUrl: null,
                verified: is_bool($user['verified'] ?? null) ? $user['verified'] : null,
                official: null,
                protected: null,
                registeredAt: null,
                followersCount: null,
                followingCount: null,
                postsCount: null,
            );
        }

        throw new InvalidTwitterApiResponseException;
    }

    /** @return list<TwitterMediaData> */
    private function media(array $keys, array $includes): array
    {
        $indexed = [];
        foreach ($this->items($includes, 'media') as $item) {
            $indexed[$this->required($item['media_key'] ?? null)] = $item;
        }

        $media = [];
        foreach ($keys as $position => $key) {
            $key = $this->required($key);
            $item = $indexed[$key] ?? null;
            unset($indexed[$key]);
            $type = match ($item['type'] ?? null) {
                'photo' => 'image',
                'video', 'animated_gif' => $item['type'],
                default => null,
            };
            if ($type === null) {
                continue;
            }

            $source = $this->url($item['url'] ?? null);
            $mime = null;
            if ($type !== 'image' && $source === null) {
                $best = -1;
                foreach ($this->items($item, 'variants') as $variant) {
                    $url = $this->url($variant['url'] ?? null);
                    $rate = $this->number($variant, 'bit_rate') ?? 0;
                    if (($variant['content_type'] ?? null) === 'video/mp4' && $url !== null && $rate > $best) {
                        $source = $url;
                        $best = $rate;
                        $mime = 'video/mp4';
                    }
                }
            }

            // A thumbnail alone cannot represent a complete video.
            if ($source === null) {
                continue;
            }

            $media[] = new TwitterMediaData(
                externalMediaId: $key,
                type: $type,
                sourceUrl: $source,
                previewUrl: $this->url($item['preview_image_url'] ?? null),
                mimeType: $mime,
                width: $this->number($item, 'width'),
                height: $this->number($item, 'height'),
                durationMs: $this->number($item, 'duration_ms'),
                altText: is_string($item['alt_text'] ?? null) ? $item['alt_text'] : null,
                position: $position,
                isPreview: false,
            );
        }

        return $media;
    }

    private function entities(array $entities, string $group, string $field): array
    {
        $values = [];
        foreach ($this->items($entities, $group) as $entity) {
            $value = $group === 'urls'
                ? $this->url($entity[$field] ?? $entity['url'] ?? null)
                : $this->required($entity[$field] ?? null);
            if ($value !== null) {
                $values[] = $value;
            }
        }

        return array_values(array_unique($values));
    }

    private function items(array $data, string $key): array
    {
        $items = array_key_exists($key, $data) ? $data[$key] : [];

        return is_array($items) && array_is_list($items) ? $items : throw new InvalidTwitterApiResponseException;
    }

    private function required(mixed $value): string
    {
        return is_string($value) && trim($value) !== '' ? $value : throw new InvalidTwitterApiResponseException;
    }

    private function id(mixed $value): string
    {
        return ctype_digit($this->required($value)) ? $value : throw new InvalidTwitterApiResponseException;
    }

    private function url(mixed $value): ?string
    {
        return is_string($value) && filter_var($value, FILTER_VALIDATE_URL)
            && in_array(parse_url($value, PHP_URL_SCHEME), ['http', 'https'], true) ? $value : null;
    }

    private function number(array $data, string $key): ?int
    {
        $value = $data[$key] ?? null;

        return $value === null || (is_int($value) && $value >= 0) ? $value : throw new InvalidTwitterApiResponseException;
    }

    private function date(mixed $value): ?DateTimeImmutable
    {
        if ($value === null) {
            return null;
        }

        if (! preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})$/D', $this->required($value))) {
            throw new InvalidTwitterApiResponseException;
        }

        try {
            $date = new DateTimeImmutable($value);
        } catch (DateMalformedStringException) {
            throw new InvalidTwitterApiResponseException;
        }

        return DateTimeImmutable::getLastErrors() === false ? $date : throw new InvalidTwitterApiResponseException;
    }
}
