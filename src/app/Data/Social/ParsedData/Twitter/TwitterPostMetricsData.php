<?php

declare(strict_types=1);

namespace App\Data\Social\ParsedData\Twitter;

final readonly class TwitterPostMetricsData
{
    public function __construct(
        public ?int $replies,
        public ?int $reposts,
        public ?int $quotes,
        public ?int $likes,
        public ?int $bookmarks,
        public ?int $views,
    ) {}
}
