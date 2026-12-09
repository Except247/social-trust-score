<?php

namespace App\Data\Social\PostDetails\Twitter;

use App\Data\Social\ParsedData\Twitter\TwitterAuthorData;
use App\Data\Social\ParsedData\Twitter\TwitterPostMetricsData;
use App\Data\Social\PostDetails\SocialPostDetailsInterface;

final readonly class TwitterPostDetailsData implements SocialPostDetailsInterface
{
    public function __construct(
        public TwitterAuthorData $author,
        public TwitterPostMetricsData $metrics,
        public array $hashtags,
        public array $mentions,
        public array $links,
        public bool $isReply,
        public bool $isQuotePost,
        public ?string $quotedPostId,
        public ?string $conversationId,
    ) {}
}
