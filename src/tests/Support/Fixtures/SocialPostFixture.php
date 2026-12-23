<?php

declare(strict_types=1);

namespace Tests\Support\Fixtures;

use App\Data\Social\ParsedData\Twitter\TwitterAuthorData;
use App\Data\Social\ParsedData\Twitter\TwitterPostMetricsData;
use App\Data\Social\PostDetails\Twitter\TwitterPostDetailsData;
use App\Data\Social\RegisteredSocialPostData;
use App\Data\Social\SocialPostData;
use App\Domain\Social\Enums\SocialPlatformType;
use App\Services\Social\SocialPostRegistrationService;

final class SocialPostFixture
{
    public static function make(
        string $postId,
        string $authorId,
        string $text,
    ): SocialPostData {
        $username = 'test_user_' . $authorId;

        $author = new TwitterAuthorData(
            externalId: $authorId,
            username: $username,
            handle: '@' . $username,
            displayName: 'Test Author ' . $authorId,
            profileUrl: 'https://x.com/' . $username,
            websiteUrl: null,
            description: null,
            location: null,
            avatarUrl: null,
            bannerUrl: null,
            verified: false,
            official: false,
            protected: false,
            registeredAt: null,
            followersCount: null,
            followingCount: null,
            postsCount: null,
        );

        $metrics = new TwitterPostMetricsData(
            replies: 0,
            reposts: 0,
            quotes: 0,
            likes: 0,
            bookmarks: 0,
            views: 0,
        );

        $details = new TwitterPostDetailsData(
            author: $author,
            metrics: $metrics,
            hashtags: [],
            mentions: [],
            links: [],
            isReply: false,
            isQuotePost: false,
            quotedPostId: null,
            conversationId: null,
        );

        return new SocialPostData(
            socialPlatformType: SocialPlatformType::Twitter,
            externalPostId: $postId,
            url: 'https://x.com/' . $username . '/status/' . $postId,
            textContent: $text,
            media: [],
            publishDate: null,
            language: 'en',
            platformData: $details,
            hasCompleteMedia: true,
        );
    }

    public static function register(
        string $postId,
        string $authorId,
        string $text,
    ): RegisteredSocialPostData {
        return app(SocialPostRegistrationService::class)
            ->register(
                self::make($postId, $authorId, $text),
            );
    }
}
