<?php

declare(strict_types=1);

namespace App\Services\Social;

use App\Data\Social\ParsedData\Twitter\TwitterMediaData;
use App\Data\Social\PostDetails\Twitter\TwitterPostDetailsData;
use App\Data\Social\RegisteredSocialPostData;
use App\Data\Social\SocialPostData;
use App\Domain\Social\Enums\MediaDownloadStatus;
use App\Domain\Social\Enums\PlatformCode;
use App\Domain\Social\Enums\PostAvailabilityStatus;
use App\Domain\Social\Enums\SocialPlatformType;
use App\Models\MediaAsset;
use App\Models\SocialAccount;
use App\Models\SocialPlatform;
use App\Models\SocialPost;
use App\Models\SocialPostVersion;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final readonly class SocialPostRegistrationService
{
    public function __construct(
        private CanonicalJson $canonicalJson,
    ) {
    }

    public function register(SocialPostData $data): RegisteredSocialPostData
    {
        $observedAt = now();
        return DB::transaction(function () use ($observedAt, $data): RegisteredSocialPostData {
            $platform = $this->resolvePlatform($data->socialPlatformType);
            $details = $this->twitterDetails($data);

            $account = $this->registerAccount(
                $platform,
                $details,
                $observedAt,
            );

            $post = $this->registerPost(
                $data,
                $platform,
                $account,
                $observedAt,
            );

            $version = $this->registerVersion(
                $post,
                $platform,
                $data,
                $details,
                $observedAt,
            );

            $post->update(['current_version_id' => $version->id]);

            return new RegisteredSocialPostData($data, $version->id, $version->text === $data->textContent);
        }, 3);
    }

    private function resolvePlatform(
        SocialPlatformType $type,
    ): SocialPlatform {
        $code = match ($type) {
            SocialPlatformType::Twitter => PlatformCode::Twitter,
        };

        return SocialPlatform::query()
            ->where('code', $code)
            ->firstOrFail();
    }

    private function twitterDetails(
        SocialPostData $data,
    ): TwitterPostDetailsData {
        if (! $data->platformData instanceof TwitterPostDetailsData) {
            throw new InvalidArgumentException(
                'Twitter post details expected.',
            );
        }

        return $data->platformData;
    }

    private function registerAccount(
        SocialPlatform $platform,
        TwitterPostDetailsData $details,
        mixed $observedAt,
    ): SocialAccount {
        $author = $details->author;

        if ($author->externalId === null) {
            throw new InvalidArgumentException(
                'Twitter author external ID is required.',
            );
        }

        $account = SocialAccount::query()->firstOrCreate(
            [
                'platform_id' => $platform->id,
                'external_id' => $author->externalId,
            ],
            [
                'first_seen_at' => $observedAt,
            ],
        );

        $account->fill(array_filter([
            'handle' => $author->handle,
            'display_name' => $author->displayName,
            'profile_url' => $author->profileUrl,
            'is_official' => $author->official,
            'last_seen_at' => $observedAt,
        ], static fn ($value) => $value !== null));

        $account->save();

        return $account;
    }

    private function registerPost(
        SocialPostData $data,
        SocialPlatform $platform,
        SocialAccount $account,
        mixed $observedAt,
    ): SocialPost {
        $post = SocialPost::query()->firstOrCreate(
            [
                'platform_id' => $platform->id,
                'external_id' => $data->externalPostId,
            ],
            [
                'account_id' => $account->id,
                'canonical_url' => $data->url,
                'language' => $data->language,
                'published_at' => $data->publishDate,
                'availability_status' => PostAvailabilityStatus::Active,
                'first_seen_at' => $observedAt,
                'last_seen_at' => $observedAt,
            ],
        );

        $post = SocialPost::query()
            ->lockForUpdate()
            ->findOrFail($post->id);

        $post->fill(array_filter([
            'account_id' => $account->id,
            'canonical_url' => $data->url,
            'language' => $data->language,
            'published_at' => $data->publishDate,
            'availability_status' => PostAvailabilityStatus::Active,
            'last_seen_at' => $observedAt,
        ], static fn ($value) => $value !== null));

        $post->save();

        return $post;
    }

    private function registerVersion(
        SocialPost $post,
        SocialPlatform $platform,
        SocialPostData $data,
        TwitterPostDetailsData $details,
        mixed $observedAt,
    ): SocialPostVersion {
        $current = $post->current_version_id === null
            ? null
            : $post->versions()->find($post->current_version_id);

        if ($current !== null && ! $data->hasCompleteMedia) {
            return $current;
        }

        $media = $data->hasCompleteMedia ? $this->orderedMedia($data) : [];
        $content = ['text' => $data->textContent];
        if ($data->hasCompleteMedia) {
            $content['media_ids'] = array_map('strval', array_keys($media));
        }

        $contentHash = $this->canonicalJson->hash($content);
        if ($current !== null
            && is_array($current->normalized_data['media_ids'] ?? null)
            && $current->content_hash === $contentHash) {
            return $current;
        }

        $normalizedData = $content + [
            'language' => $data->language,
            'published_at' => $data->publishDate?->format(DATE_ATOM),
            'hashtags' => $details->hashtags,
            'mentions' => $details->mentions,
            'links' => $details->links,
        ];

        $versionNumber = ((int) $post->versions()->max('version_number')) + 1;

        $version = $post->versions()->create([
            'version_number' => $versionNumber,
            'text' => $data->textContent,
            'content_hash' => $contentHash,
            'normalized_data' => $normalizedData,
            'observed_at' => $observedAt,
        ]);

        $this->registerMedia($version, $platform, $media);

        return $version;
    }

    /** @param array<string|int, TwitterMediaData> $media */
    private function registerMedia(SocialPostVersion $version, SocialPlatform $platform, array $media): void
    {
        foreach ($media as $externalId => $item) {
            $metadata = [
                'source_url' => $item->sourceUrl,
                'preview_url' => $item->previewUrl,
                'mime_type' => $item->mimeType,
                'width' => $item->width,
                'height' => $item->height,
                'duration_ms' => $item->durationMs,
                'alt_text' => $item->altText,
                'is_preview' => $item->isPreview,
            ];

            $asset = MediaAsset::query()->firstOrCreate(
                ['platform_id' => $platform->id, 'external_id' => (string) $externalId],
                [
                    'type' => $item->type,
                    'source_url' => $item->sourceUrl,
                    'mime_type' => $item->mimeType,
                    'width' => $item->width,
                    'height' => $item->height,
                    'duration_ms' => $item->durationMs,
                    'download_status' => MediaDownloadStatus::Pending,
                ],
            );

            $version->media()->attach($asset->id, [
                'position' => $item->position,
                'metadata' => $this->canonicalJson->encode($metadata),
            ]);
        }
    }

    /** @return array<string|int, TwitterMediaData> */
    private function orderedMedia(SocialPostData $data): array
    {
        $items = $data->media;
        usort($items, static fn (TwitterMediaData $a, TwitterMediaData $b): int => $a->position <=> $b->position);

        $media = [];
        $positions = [];
        foreach ($items as $item) {
            $externalId = $item->externalMediaId ?: $this->htmlMediaId($data, $item);

            if (isset($media[$externalId]) || isset($positions[$item->position]) || $item->position < 0) {
                throw new InvalidArgumentException('Media identifiers and non-negative positions must be unique within a version.');
            }

            $media[$externalId] = $item;
            $positions[$item->position] = true;
        }

        return $media;
    }

    private function htmlMediaId(SocialPostData $data, TwitterMediaData $item): string
    {
        $host = strtolower((string) parse_url($item->sourceUrl, PHP_URL_HOST));
        $path = (string) parse_url($item->sourceUrl, PHP_URL_PATH);

        if ($host === '' || $path === '') {
            throw new InvalidArgumentException('An absolute media URL is required when the platform provides no media ID.');
        }

        if ($host === 'pbs.twimg.com' && str_starts_with($path, '/media/')) {
            $path = preg_replace('/(?:\.(?:jpg|jpeg|png|webp|gif))?(?::(?:thumb|small|medium|large|orig))?$/i', '', $path);
        }

        return 'html:'.$this->canonicalJson->hash([
            'post' => $data->externalPostId,
            'type' => $item->type,
            'host' => $host,
            'path' => $path,
        ]);
    }
}
