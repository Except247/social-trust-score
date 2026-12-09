<?php

declare(strict_types=1);

namespace App\Data\Social;

use App\Domain\Social\Enums\PlatformCode;
use App\Domain\Social\Enums\SocialPostPayloadFormat;
use DateTimeImmutable;

final readonly class RawPostPayloadData
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public PlatformCode $platformCode,
        public string $externalPostId,
        public array $payload,
        public DateTimeImmutable $receivedAt,
        public ?string $collectorVersion = null,
        public ?string $parserVersion = null,
        public ?SocialPostPayloadFormat $payloadFormat = null,
        public ?string $sourceUrl = null,
        public ?string $finalUrl = null,
        public ?int $httpStatus = null,
        public ?string $contentType = null,
        public ?string $rawContent = null,
    ) {}
}
