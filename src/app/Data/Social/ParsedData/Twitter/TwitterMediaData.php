<?php

declare(strict_types=1);

namespace App\Data\Social\ParsedData\Twitter;

final readonly class TwitterMediaData
{
    public function __construct(
        public ?string $externalMediaId,
        public string $type,
        public string $sourceUrl,
        public ?string $previewUrl,
        public ?string $mimeType,
        public ?int $width,
        public ?int $height,
        public ?int $durationMs,
        public ?string $altText,
        public int $position,
        public bool $isPreview,
    ) {}
}
