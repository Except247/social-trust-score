<?php

namespace App\Data\Social;

use App\Data\Social\PostAnalysis\SocialPostAnalysisInterface;
use App\Data\Social\PostDetails\SocialPostDetailsInterface;
use App\Domain\Social\Enums\SocialPlatformType;
use DateTimeImmutable;

final readonly class SocialPostData
{
    public function __construct(
        public SocialPlatformType $socialPlatformType,
        public string $externalPostId,
        public string $url,
        public string $textContent,
        public array $media,
        public ?DateTimeImmutable $publishDate,
        public ?string $language,
        public SocialPostDetailsInterface $platformData,
        public ?SocialPostAnalysisInterface $postAnalysisData = null,
        public bool $hasCompleteMedia = false,
    ) {}

    public function withAnalysis(
        SocialPostAnalysisInterface $analysisData,
    ): self {
        return new self(
            socialPlatformType: $this->socialPlatformType,
            externalPostId: $this->externalPostId,
            url: $this->url,
            textContent: $this->textContent,
            media: $this->media,
            publishDate: $this->publishDate,
            language: $this->language,
            platformData: $this->platformData,
            postAnalysisData: $analysisData,
            hasCompleteMedia: $this->hasCompleteMedia,
        );
    }
}
