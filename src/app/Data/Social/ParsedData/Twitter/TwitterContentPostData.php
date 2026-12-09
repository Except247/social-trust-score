<?php

declare(strict_types=1);

namespace App\Data\Social\ParsedData\Twitter;

use DateTimeImmutable;

final readonly class TwitterContentPostData
{
    /**
     * @param  list<TwitterMediaData>  $media
     * @param  list<string>  $hashtags
     * @param  list<string>  $mentions
     * @param  list<string>  $links
     */
    public function __construct(
        public string $textContent,
        public TwitterAuthorData $author,
        public array $media,
        public TwitterPostMetricsData $metrics,
        public ?DateTimeImmutable $publishDate,
        public ?string $language,
        public array $hashtags,
        public array $mentions,
        public array $links,
        public bool $isReply,
        public bool $isQuotePost,
        public ?string $quotedPostId,
        public ?string $conversationId,
        public bool $hasCompleteMedia = false,
    ) {}

    public function withAuthor(TwitterAuthorData $author): self
    {
        return new self(
            textContent: $this->textContent,
            author: $author,
            media: $this->media,
            metrics: $this->metrics,
            publishDate: $this->publishDate,
            language: $this->language,
            hashtags: $this->hashtags,
            mentions: $this->mentions,
            links: $this->links,
            isReply: $this->isReply,
            isQuotePost: $this->isQuotePost,
            quotedPostId: $this->quotedPostId,
            conversationId: $this->conversationId,
            hasCompleteMedia: $this->hasCompleteMedia,
        );
    }

}
