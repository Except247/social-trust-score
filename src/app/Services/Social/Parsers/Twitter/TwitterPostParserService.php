<?php

namespace App\Services\Social\Parsers\Twitter;

use App\Data\Social\PostDetails\Twitter\TwitterPostDetailsData;
use App\Data\Social\SocialPostData;
use App\Domain\Social\Contracts\SocialPostParserInterface;
use App\Domain\Social\Enums\SocialPlatformType;

class TwitterPostParserService implements SocialPostParserInterface
{
    public function __construct(
        private readonly TwitterUrlParserService $urlParser,
        private readonly TwitterApiParserService $apiParser,
    ) {}

    public function parse(string $url): SocialPostData
    {
        $urlData = $this->urlParser->parse($url);
        $postData = $this->apiParser->parse($urlData);

        return new SocialPostData(
            socialPlatformType: SocialPlatformType::Twitter,
            externalPostId: $urlData->externalPostId,
            url: $urlData->canonicalUrl,
            textContent: $postData->textContent,
            media: $postData->media,
            publishDate: $postData->publishDate,
            language: $postData->language,
            platformData: new TwitterPostDetailsData(
                author: $postData->author,
                metrics: $postData->metrics,
                hashtags: $postData->hashtags,
                mentions: $postData->mentions,
                links: $postData->links,
                isReply: $postData->isReply,
                isQuotePost: $postData->isQuotePost,
                quotedPostId: $postData->quotedPostId,
                conversationId: $postData->conversationId,
            ),
            hasCompleteMedia: $postData->hasCompleteMedia,
        );
    }
}
