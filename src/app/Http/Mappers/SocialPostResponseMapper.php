<?php

declare(strict_types=1);

namespace App\Http\Mappers;

use App\Data\Claims\ClaimAnalysisData;
use App\Data\Social\ParsedData\Twitter\TwitterAuthorData;
use App\Data\Social\ParsedData\Twitter\TwitterMediaData;
use App\Data\Social\ParsedData\Twitter\TwitterPostMetricsData;
use App\Data\Social\PostAnalysis\SocialPostAnalysisInterface;
use App\Data\Social\PostAnalysis\Twitter\TwitterPostAnalysisData;
use App\Data\Social\PostDetails\Twitter\TwitterPostDetailsData;
use App\Data\Social\SocialPostData;
use LogicException;

final class SocialPostResponseMapper
{
    /** @return array<string, mixed> */
    public function map(SocialPostData $post): array
    {
        return [
            'platform' => $post->socialPlatformType->value,
            'externalPostId' => $post->externalPostId,
            'url' => $post->url,
            'textContent' => $post->textContent,
            'publishDate' => $post->publishDate?->format(DATE_ATOM),
            'language' => $post->language,
            'media' => array_map($this->media(...), $post->media),
            'platformDetails' => $this->platformDetails($post->platformData),
            'analysis' => $this->analysis($post->postAnalysisData),
        ];
    }

    /** @return array<string, mixed> */
    private function platformDetails(object $details): array
    {
        if (! $details instanceof TwitterPostDetailsData) {
            throw new LogicException(sprintf('HTTP mapping is not implemented for %s.', $details::class));
        }

        return [
            'type' => 'twitter',
            'author' => $this->author($details->author),
            'metrics' => $this->metrics($details->metrics),
            'hashtags' => $details->hashtags,
            'mentions' => $details->mentions,
            'links' => $details->links,
            'isReply' => $details->isReply,
            'isQuotePost' => $details->isQuotePost,
            'quotedPostId' => $details->quotedPostId,
            'conversationId' => $details->conversationId,
        ];
    }

    /** @return array<string, string|int|bool|null> */
    private function author(TwitterAuthorData $author): array
    {
        return [
            'externalId' => $author->externalId,
            'username' => $author->username,
            'handle' => $author->handle,
            'displayName' => $author->displayName,
            'profileUrl' => $author->profileUrl,
            'websiteUrl' => $author->websiteUrl,
            'description' => $author->description,
            'location' => $author->location,
            'avatarUrl' => $author->avatarUrl,
            'bannerUrl' => $author->bannerUrl,
            'verified' => $author->verified,
            'official' => $author->official,
            'protected' => $author->protected,
            'registeredAt' => $author->registeredAt?->format(DATE_ATOM),
            'followersCount' => $author->followersCount,
            'followingCount' => $author->followingCount,
            'postsCount' => $author->postsCount,
        ];
    }

    /** @return array<string, string|int|bool|null> */
    private function media(TwitterMediaData $media): array
    {
        return [
            'externalMediaId' => $media->externalMediaId,
            'type' => $media->type,
            'sourceUrl' => $media->sourceUrl,
            'previewUrl' => $media->previewUrl,
            'mimeType' => $media->mimeType,
            'width' => $media->width,
            'height' => $media->height,
            'durationMs' => $media->durationMs,
            'altText' => $media->altText,
            'position' => $media->position,
            'isPreview' => $media->isPreview,
        ];
    }

    /** @return array<string, int|null> */
    private function metrics(TwitterPostMetricsData $metrics): array
    {
        return [
            'replies' => $metrics->replies,
            'reposts' => $metrics->reposts,
            'quotes' => $metrics->quotes,
            'likes' => $metrics->likes,
            'bookmarks' => $metrics->bookmarks,
            'views' => $metrics->views,
        ];
    }

    private function analysis(
        ?SocialPostAnalysisInterface $analysis,
    ): ?array {
        if ($analysis === null) {
            return null;
        }

        if (! $analysis instanceof TwitterPostAnalysisData) {
            throw new LogicException(sprintf(
                'HTTP analysis mapping is not implemented for %s.',
                $analysis::class,
            ));
        }

        return [
            'claims' => array_map(
                $this->claim(...),
                $analysis->claimList,
            ),
        ];
    }

    private function claim(ClaimAnalysisData $claim): array
    {
        return [
            'id' => $claim->id,
            'textClaim' => $claim->textClaim,
            'normalizedClaim' => $claim->normalizedClaim,
            'subject' => $claim->subject !== null
                ? [
                    'id' => $claim->subject->id,
                    'name' => $claim->subject->name,
                ]
                : null,
            'verification' => [
                'status' => $claim->verification->status->value,
                'verdict' => $claim->verification->verdict?->value,
                'confidence' => $claim->verification->confidence,
                'checkedAt' => $claim->verification->checkedAt?->format(
                    DATE_ATOM,
                ),
            ],
        ];
    }
}
