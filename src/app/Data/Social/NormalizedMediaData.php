<?php

declare(strict_types=1);

namespace App\Data\Social;

use App\Domain\Social\Enums\MediaType;

final readonly class NormalizedMediaData
{
    /** @param array<string, mixed>|null $metadata */
    public function __construct(
        public string $externalMediaId,
        public MediaType $type,
        public ?string $sourceUrl,
        public ?string $mimeType,
        public ?int $width,
        public ?int $height,
        public ?int $durationMs,
        public ?array $metadata,
        public int $position,
        public ?string $previewUrl = null,
        public ?string $altText = null,
    ) {}
}
