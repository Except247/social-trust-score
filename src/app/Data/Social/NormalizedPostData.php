<?php

declare(strict_types=1);

namespace App\Data\Social;

use App\Domain\Social\Enums\PlatformCode;
use App\Domain\Social\Enums\PostAvailabilityStatus;
use DateTimeImmutable;

final readonly class NormalizedPostData
{
    /**
     * @param  array<string, mixed>|null  $accountMetadata
     * @param  array<string, mixed>|null  $normalizedMetadata
     * @param  list<NormalizedMediaData>  $media
     */
    public function __construct(
        public PlatformCode $platformCode,
        public string $externalPostId,
        public ?string $accountExternalId,
        public ?string $accountHandle,
        public ?string $accountDisplayName,
        public ?string $accountProfileUrl,
        public ?bool $accountIsOfficial,
        public ?array $accountMetadata,
        public ?string $canonicalUrl,
        public string $text,
        public ?string $language,
        public ?DateTimeImmutable $publishedAt,
        public ?string $replyToExternalPostId,
        public ?string $quotedExternalPostId,
        public ?string $repostedExternalPostId,
        public PostAvailabilityStatus $availabilityStatus,
        public ?array $normalizedMetadata,
        public array $media = [],
        public ?string $accountAvatarUrl = null,
        public ?bool $accountIsVerified = null,
        public ?NormalizedPostEntitiesData $entities = null,
        public ?NormalizedPostMetricsData $metrics = null,
        public ?string $replyToAuthorExternalId = null,
        public ?string $replyToUrl = null,
        public ?string $quotedPostUrl = null,
        public ?string $repostedPostUrl = null,
    ) {}
}
