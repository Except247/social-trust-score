<?php

declare(strict_types=1);

namespace App\Data\Social;

final readonly class NormalizedPostMetricsData
{
    public function __construct(
        public ?int $replies = null,
        public ?int $reposts = null,
        public ?int $quotes = null,
        public ?int $likes = null,
        public ?int $bookmarks = null,
        public ?int $views = null,
    ) {}

    /** @return array<string, int|null> */
    public function toArray(): array
    {
        return [
            'replies' => $this->replies,
            'reposts' => $this->reposts,
            'quotes' => $this->quotes,
            'likes' => $this->likes,
            'bookmarks' => $this->bookmarks,
            'views' => $this->views,
        ];
    }
}
