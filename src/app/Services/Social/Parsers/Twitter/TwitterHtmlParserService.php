<?php

declare(strict_types=1);

namespace App\Services\Social\Parsers\Twitter;

use App\Data\Social\ParsedData\Twitter\TwitterAuthorData;
use App\Data\Social\ParsedData\Twitter\TwitterContentPostData;
use App\Data\Social\ParsedData\Twitter\TwitterMediaData;
use App\Data\Social\ParsedData\Twitter\TwitterPostMetricsData;
use App\Data\Social\SocialPostUrlData;
use App\Domain\Social\Exceptions\TwitterHtml\InvalidTwitterHtmlResponseException;
use App\Domain\Social\Exceptions\TwitterHtml\TwitterHtmlAccessRestrictedException;
use App\Domain\Social\Exceptions\TwitterHtml\TwitterHtmlContentUnavailableException;
use DateTimeImmutable;
use DOMDocument;
use DOMElement;
use DOMXPath;
use JsonException;

final readonly class TwitterHtmlParserService
{
    private const MAX_STRUCTURED_JSON_SIZE = 262_144;

    private const MAX_HYDRATION_JSON_SIZE = 2_097_152;

    public function __construct(
        private TwitterPostHtmlLoader $loader,
        private TwitterUrlParserService $urlParser,
        private TwitterAuthorHtmlParserService $authorParser,
    ) {}

    public function parse(
        SocialPostUrlData $urlData,
    ): TwitterContentPostData {
        $html = $this->loader->load($urlData);

        return $this->parseHtml(
            html: $html,
            urlData: $urlData,
        );
    }

    private function parseHtml(
        string $html,
        SocialPostUrlData $urlData,
    ): TwitterContentPostData {
        $xpath = $this->createXPath($html);

        $this->validatePageAccess($xpath);
        $this->validateDeclaredPost($xpath, $urlData->externalPostId);

        $structuredPost = $this->extractStructuredPost(
            xpath: $xpath,
            postId: $urlData->externalPostId,
        );

        $textContent = $this->extractText(
            xpath: $xpath,
            structuredPost: $structuredPost,
        );

        $baseAuthor = $this->extractAuthor(
            xpath: $xpath,
            structuredPost: $structuredPost,
            urlData: $urlData,
        );

        $author = $this->authorParser->parse(
            username: $baseAuthor->username,
            postAuthor: $baseAuthor,
        );

        $media = $this->extractMedia(
            xpath: $xpath,
            structuredPost: $structuredPost,
            avatarUrl: $author->avatarUrl,
        );

        $metrics = $this->extractMetrics($structuredPost, $xpath, $urlData->externalPostId);

        $publishDate = $this->extractPublishDate(
            xpath: $xpath,
            structuredPost: $structuredPost,
        );

        $language = $this->extractLanguage($xpath);

        $hashtags = $this->extractHashtags($textContent);
        $mentions = $this->extractMentions($textContent);

        $links = $this->extractLinks(
            xpath: $xpath,
            textContent: $textContent,
            urlData: $urlData,
            author: $author,
        );

        $isReply = $this->extractIsReply(
            structuredPost: $structuredPost,
        );

        $isQuotePost = $this->extractIsQuotePost(
            structuredPost: $structuredPost,
        );

        $quotedPostId = $this->extractQuotedPostId(
            structuredPost: $structuredPost,
        );

        $conversationId = $this->extractConversationId(
            structuredPost: $structuredPost,
        );

        return new TwitterContentPostData(
            textContent: $textContent,
            author: $author,
            media: $media,
            metrics: $metrics,
            publishDate: $publishDate,
            language: $language,
            hashtags: $hashtags,
            mentions: $mentions,
            links: $links,
            isReply: $isReply,
            isQuotePost: $isQuotePost,
            quotedPostId: $quotedPostId,
            conversationId: $conversationId,
            hasCompleteMedia: $this->hasCompleteMedia($structuredPost, $media),
        );
    }

    private function createXPath(string $html): DOMXPath
    {
        $document = new DOMDocument;

        $previousState = libxml_use_internal_errors(true);

        $loaded = $document->loadHTML(
            '<?xml encoding="UTF-8">'.$html,
            LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING,
        );

        libxml_clear_errors();
        libxml_use_internal_errors($previousState);

        if (! $loaded) {
            throw new InvalidTwitterHtmlResponseException(
                'Twitter HTML could not be parsed.',
            );
        }

        return new DOMXPath($document);
    }

    private function validatePageAccess(DOMXPath $xpath): void
    {
        $signals = strtolower(implode(' ', [
            $this->nodeText($xpath, '//title') ?? '',
            $this->meta($xpath, 'name', 'robots') ?? '',
            $this->meta($xpath, 'property', 'og:title') ?? '',
        ]));

        $loginSignals = preg_match_all(
            '/\b(log in|sign in|create an account|protected account|age-restricted)\b/i',
            $signals,
        );

        $challengeSignals = preg_match_all(
            '/\b(captcha|challenge|verify you are human|unusual activity|javascript is disabled)\b/i',
            $signals,
        );

        if (($loginSignals + $challengeSignals) >= 2) {
            throw new TwitterHtmlAccessRestrictedException;
        }
    }

    private function validateDeclaredPost(DOMXPath $xpath, string $postId): void
    {
        $declaredUrl = $this->attribute(
            $xpath,
            '//link[translate(@rel, "CANONICAL", "canonical")="canonical"][1]',
            'href',
        ) ?? $this->meta($xpath, 'property', 'og:url');

        if ($declaredUrl !== null && $this->urlParser->supports($declaredUrl)
            && $this->urlParser->parse($declaredUrl)->externalPostId !== $postId) {
            throw new InvalidTwitterHtmlResponseException;
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function extractStructuredPost(
        DOMXPath $xpath,
        string $postId,
    ): array {
        $jsonLd = $this->extractJsonLdPost($xpath, $postId);

        if ($jsonLd !== []) {
            return $jsonLd;
        }

        return $this->extractMicrodataPost($xpath, $postId);
    }

    /**
     * @return array<string, mixed>
     */
    private function extractJsonLdPost(
        DOMXPath $xpath,
        string $postId,
    ): array {
        foreach ($xpath->query('//script[@type="application/ld+json"]') ?: [] as $script) {
            if (strlen($script->textContent) > self::MAX_STRUCTURED_JSON_SIZE) {
                continue;
            }

            try {
                $decoded = json_decode(
                    $script->textContent,
                    true,
                    64,
                    JSON_THROW_ON_ERROR,
                );
            } catch (JsonException) {
                continue;
            }

            foreach ($this->findJsonObjects($decoded) as $object) {
                $type = $object['@type'] ?? null;

                $identifier = (string) (
                    $object['identifier']
                    ?? $object['url']
                    ?? ''
                );

                if (
                    $type === 'SocialMediaPosting'
                    && (
                        $identifier === $postId
                        || ($this->urlParser->supports($identifier)
                            && $this->urlParser->parse($identifier)->externalPostId === $postId)
                    )
                ) {
                    return $object;
                }
            }
        }

        return [];
    }

    /**
     * @return array<string, mixed>
     */
    private function extractMicrodataPost(
        DOMXPath $xpath,
        string $postId,
    ): array {
        $article = $xpath->query(
            sprintf(
                '//article[@data-tweet-id="%s" and @itemtype="https://schema.org/SocialMediaPosting"][1]',
                $postId,
            ),
        )?->item(0);

        if (! $article instanceof DOMElement) {
            return [];
        }

        $value = function (string $itemProp) use ($xpath, $article): ?string {
            $node = $xpath->query(
                sprintf('.//*[@itemprop="%s"][1]', $itemProp),
                $article,
            )?->item(0);

            if (! $node instanceof DOMElement) {
                return null;
            }

            return $this->normalizeString(
                $node->getAttribute('content') ?: $node->textContent,
            );
        };

        $authorNode = $xpath->query(
            './/*[@itemprop="author" and @itemtype="https://schema.org/Person"][1]',
            $article,
        )?->item(0);

        $author = [];

        if ($authorNode instanceof DOMElement) {
            $authorValue = function (string $itemProp) use (
                $xpath,
                $authorNode,
            ): ?string {
                $node = $xpath->query(
                    sprintf('.//*[@itemprop="%s"][1]', $itemProp),
                    $authorNode,
                )?->item(0);

                if (! $node instanceof DOMElement) {
                    return null;
                }

                return $this->normalizeString(
                    $node->getAttribute('content') ?: $node->textContent,
                );
            };

            $author = [
                'identifier' => $authorValue('identifier'),
                'alternateName' => $authorValue('alternateName'),
                'name' => $authorValue('name'),
                'url' => $authorValue('url'),
                'image' => $authorValue('image'),
            ];
        }

        return [
            '@type' => 'SocialMediaPosting',
            'identifier' => $value('identifier'),
            'url' => $value('url'),
            'articleBody' => $value('articleBody'),
            'datePublished' => $value('datePublished'),
            'image' => $value('image'),
            'video' => $value('video'),
            'author' => $author,
        ];
    }

    /**
     * @param  array<string, mixed>  $structuredPost
     */
    private function extractText(
        DOMXPath $xpath,
        array $structuredPost,
    ): string {
        $domText = $this->nodeText($xpath, '//*[@data-testid="tweetText"][1]');
        $pageTitle = strtolower($this->nodeText($xpath, '//title') ?? '');
        $openGraphTitle = strtolower($this->meta($xpath, 'property', 'og:title') ?? '');

        if ($structuredPost === [] && $domText === null
            && (in_array($pageTitle, ['x', 'x / x', 'twitter / x'], true)
                || in_array($openGraphTitle, ['x', 'x / x'], true))) {
            throw new TwitterHtmlContentUnavailableException;
        }

        $candidates = [
            $structuredPost['articleBody'] ?? null,
            $domText,
            $this->meta($xpath, 'property', 'og:description'),
            $this->meta($xpath, 'name', 'twitter:description'),
        ];

        foreach ($candidates as $candidate) {
            $text = $this->normalizeText($candidate);

            if ($text !== null) {
                return $text;
            }
        }

        throw new TwitterHtmlContentUnavailableException(
            'Twitter post text could not be extracted.',
        );
    }

    /**
     * @param  array<string, mixed>  $structuredPost
     */
    private function extractAuthor(
        DOMXPath $xpath,
        array $structuredPost,
        SocialPostUrlData $urlData,
    ): TwitterAuthorData {
        $structuredAuthor = is_array($structuredPost['author'] ?? null)
            ? $structuredPost['author']
            : [];

        $urlUsername = $this->validUsername(
            $urlData->authorIdentifier,
        );

        $structuredUsername = $this->validUsername(
            $structuredAuthor['alternateName'] ?? null,
        );

        if (
            $structuredUsername !== null
            && $urlUsername !== null
            && strcasecmp($structuredUsername, $urlUsername) !== 0
        ) {
            throw new InvalidTwitterHtmlResponseException(
                'Twitter author does not match the requested URL.',
            );
        }

        $username = $structuredUsername ?? $urlUsername;

        if ($username === null) {
            throw new TwitterHtmlContentUnavailableException(
                'Twitter author username could not be extracted.',
            );
        }

        $title = $this->meta($xpath, 'property', 'og:title')
            ?? $this->meta($xpath, 'name', 'twitter:title');

        [$titleDisplayName, $titleUsername] = $this->extractAuthorFromTitle(
            $title,
        );

        if (
            $titleUsername !== null
            && strcasecmp($titleUsername, $username) !== 0
        ) {
            throw new InvalidTwitterHtmlResponseException(
                'Twitter page title contains another author.',
            );
        }

        $displayName = $this->normalizeString(
            $structuredAuthor['name'] ?? null,
        ) ?? $titleDisplayName ?? $username;

        $avatarUrl = $this->normalizeString(
            $structuredAuthor['image'] ?? null,
        );

        $authorId = $this->extractHydratedAuthorId(
            xpath: $xpath,
            postId: $urlData->externalPostId,
            username: $username,
        ) ?? $this->normalizeString(
            $structuredAuthor['identifier'] ?? null,
        );

        return new TwitterAuthorData(
            externalId: $authorId,
            username: $username,
            handle: '@'.$username,
            displayName: $displayName,
            profileUrl: 'https://x.com/'.$username,
            websiteUrl: null,
            description: null,
            location: null,
            avatarUrl: $avatarUrl,
            bannerUrl: null,
            verified: is_bool($structuredPost['verified'] ?? null)
                ? $structuredPost['verified']
                : null,
            official: null,
            protected: null,
            registeredAt: null,
            followersCount: null,
            followingCount: null,
            postsCount: null,
        );
    }

    /**
     * @param  array<string, mixed>  $structuredPost
     * @return list<TwitterMediaData>
     */
    private function extractMedia(
        DOMXPath $xpath,
        array $structuredPost,
        ?string $avatarUrl,
    ): array {
        $images = array_values(array_filter(
            $this->extractMediaUrls($structuredPost['image'] ?? null),
            static fn (string $url): bool => $url !== $avatarUrl
                && ! str_contains(
                    strtolower($url),
                    '/profile_images/',
                ),
        ));

        $videos = $this->extractMediaUrls(
            $structuredPost['video'] ?? null,
        );

        if ($images !== [] || $videos !== []) {
            $media = [];

            foreach ($images as $position => $url) {
                $media[] = new TwitterMediaData(
                    externalMediaId: null,
                    type: 'image',
                    sourceUrl: $url,
                    previewUrl: $url,
                    mimeType: null,
                    width: null,
                    height: null,
                    durationMs: null,
                    altText: null,
                    position: $position,
                    isPreview: false,
                );
            }

            foreach ($videos as $position => $url) {
                $media[] = new TwitterMediaData(
                    externalMediaId: null,
                    type: 'video',
                    sourceUrl: $url,
                    previewUrl: null,
                    mimeType: null,
                    width: null,
                    height: null,
                    durationMs: null,
                    altText: null,
                    position: count($images) + $position,
                    isPreview: false,
                );
            }

            return $media;
        }

        $imageUrl = $this->meta($xpath, 'property', 'og:image')
            ?? $this->meta($xpath, 'name', 'twitter:image');

        $altText = $this->meta(
            $xpath,
            'property',
            'og:image:alt',
        ) ?? $this->meta(
            $xpath,
            'name',
            'twitter:image:alt',
        );

        if (
            $imageUrl === null
            || $imageUrl === $avatarUrl
            || str_contains(
                strtolower($altText ?? ''),
                'profile picture',
            )
            || strtolower((string) parse_url($imageUrl, PHP_URL_HOST)) !== 'pbs.twimg.com'
            || ! str_starts_with((string) parse_url($imageUrl, PHP_URL_PATH), '/media/')
        ) {
            return [];
        }

        return [
            new TwitterMediaData(
                externalMediaId: null,
                type: 'image',
                sourceUrl: $imageUrl,
                previewUrl: $imageUrl,
                mimeType: $this->meta(
                    $xpath,
                    'property',
                    'og:image:type',
                ),
                width: $this->toInteger(
                    $this->meta(
                        $xpath,
                        'property',
                        'og:image:width',
                    ),
                ),
                height: $this->toInteger(
                    $this->meta(
                        $xpath,
                        'property',
                        'og:image:height',
                    ),
                ),
                durationMs: null,
                altText: $altText,
                position: 0,
                isPreview: true,
            ),
        ];
    }

    /** @param list<TwitterMediaData> $media */
    private function hasCompleteMedia(array $structuredPost, array $media): bool
    {
        if ($this->normalizeString($structuredPost['articleBody'] ?? null) === null) {
            return false;
        }

        if ($media === []) {
            // Missing HTML metadata alone does not establish that the post is text-only.
            return ($structuredPost['image'] ?? null) === [] && ($structuredPost['video'] ?? null) === [];
        }

        if ($media[0]->isPreview) {
            return false;
        }

        $declaredCount = 0;
        foreach (['image', 'video'] as $type) {
            $value = $structuredPost[$type] ?? null;
            if ($value !== null && ! $this->isValidMediaDeclaration($value)) {
                return false;
            }
            $declaredCount += count($this->extractMediaUrls($value));
        }

        return count($media) === $declaredCount;
    }

    private function isValidMediaDeclaration(mixed $value): bool
    {
        if (! is_array($value) || ! array_is_list($value)) {
            return $this->extractMediaUrls($value) !== [];
        }

        foreach ($value as $item) {
            if ($item === [] || ! $this->isValidMediaDeclaration($item)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $structuredPost
     */
    private function extractMetrics(
        array $structuredPost,
        DOMXPath $xpath,
        string $postId,
    ): TwitterPostMetricsData {
        $values = $this->extractHydratedMetrics($xpath, $postId);

        $statistics = is_array(
            $structuredPost['interactionStatistic'] ?? null,
        )
            ? $structuredPost['interactionStatistic']
            : [];

        foreach ($statistics as $statistic) {
            if (
                ! is_array($statistic)
                || ($statistic['@type'] ?? null) !== 'InteractionCounter'
            ) {
                continue;
            }

            $count = $this->metricCount($statistic['userInteractionCount'] ?? null);

            if ($count === null) {
                continue;
            }

            $interactionType = basename(
                (string) ($statistic['interactionType'] ?? ''),
            );

            $name = strtolower(
                (string) ($statistic['name'] ?? ''),
            );

            $key = match (true) {
                $name === 'quotes' => 'quotes',

                $interactionType === 'ReplyAction'
                || $name === 'replies' => 'replies',

                $interactionType === 'ShareAction'
                || $name === 'retweets' => 'reposts',

                $interactionType === 'InteractAction' => 'quotes',

                $interactionType === 'LikeAction'
                || $name === 'likes' => 'likes',

                $interactionType === 'ViewAction'
                || $name === 'views' => 'views',

                default => null,
            };

            if ($key !== null) {
                $values[$key] ??= $count;
            }
        }

        return new TwitterPostMetricsData(
            replies: $values['replies'] ?? null,
            reposts: $values['reposts'] ?? null,
            quotes: $values['quotes'] ?? null,
            likes: $values['likes'] ?? null,
            bookmarks: $values['bookmarks'] ?? null,
            views: $values['views'] ?? null,
        );
    }

    /** @return array<string, int> */
    private function extractHydratedMetrics(DOMXPath $xpath, string $postId): array
    {
        $values = [];
        // X embeds the GraphQL response as a quoted JSON string in its SSR scripts.
        $pattern = <<<'REGEX'
~kind:\s*"Result\.Ok",\s*value:\s*("(?:[^"\\]++|\\.)*+")~s
REGEX;

        foreach ($xpath->query('//script[not(@src) and not(@type)]') ?: [] as $script) {
            $text = $script->textContent;

            if (strlen($text) > self::MAX_HYDRATION_JSON_SIZE
                || ! str_contains($text, 'tweet_result_by_rest_id')
                || ! preg_match_all($pattern, $text, $matches)) {
                continue;
            }

            foreach ($matches[1] as $encoded) {
                $json = json_decode($encoded);
                $data = is_string($json) ? json_decode($json, true, 128, JSON_BIGINT_AS_STRING) : null;
                $wrapper = $data['data']['tweet_result_by_rest_id'] ?? null;
                $tweet = $wrapper['result'] ?? null;

                if (($wrapper['rest_id'] ?? null) !== $postId
                    || ($tweet['rest_id'] ?? null) !== $postId
                    || ($tweet['__typename'] ?? null) !== 'Tweet') {
                    continue;
                }

                $counts = $tweet['counts'] ?? [];
                foreach ([
                    'replies' => $counts['reply_count'] ?? null,
                    'reposts' => $counts['retweet_count'] ?? null,
                    'quotes' => $counts['quote_count'] ?? null,
                    'likes' => $counts['favorite_count'] ?? null,
                    'bookmarks' => $counts['bookmark_count'] ?? null,
                    'views' => $tweet['views']['count'] ?? null,
                ] as $key => $value) {
                    $count = $this->metricCount($value);

                    if ($count !== null) {
                        $values[$key] ??= $count;
                    }
                }
            }
        }

        return $values;
    }

    private function metricCount(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value >= 0 ? $value : null;
        }

        if (! is_string($value) || ! ctype_digit($value)) {
            return null;
        }

        $digits = ltrim($value, '0');
        $maximum = (string) PHP_INT_MAX;

        if (strlen($digits) > strlen($maximum)
            || (strlen($digits) === strlen($maximum) && strcmp($digits, $maximum) > 0)) {
            return null;
        }

        return (int) $digits;
    }

    /**
     * @param  array<string, mixed>  $structuredPost
     */
    private function extractPublishDate(
        DOMXPath $xpath,
        array $structuredPost,
    ): ?DateTimeImmutable {
        $candidates = [
            $structuredPost['datePublished'] ?? null,
            $this->attribute(
                $xpath,
                '//time[@datetime][1]',
                'datetime',
            ),
            $this->meta(
                $xpath,
                'property',
                'article:published_time',
            ),
        ];

        foreach ($candidates as $candidate) {
            $date = $this->toDate($candidate);

            if ($date !== null) {
                return $date;
            }
        }

        return null;
    }

    private function extractLanguage(DOMXPath $xpath): ?string
    {
        $tweetNode = $xpath->query(
            '//*[@data-testid="tweetText"][1]',
        )?->item(0);

        if ($tweetNode instanceof DOMElement) {
            $language = $this->normalizeString(
                $tweetNode->getAttribute('lang'),
            );

            if ($language !== null) {
                return $language;
            }
        }

        return $this->attribute(
            $xpath,
            '//html[1]',
            'lang',
        );
    }

    /**
     * @return list<string>
     */
    private function extractHashtags(string $textContent): array
    {
        preg_match_all(
            '/(?<!\w)#([\p{L}\p{N}_]+)/u',
            $textContent,
            $matches,
        );

        return array_values(array_unique($matches[1] ?? []));
    }

    /**
     * @return list<string>
     */
    private function extractMentions(string $textContent): array
    {
        preg_match_all(
            '/(?<!\w)@([A-Za-z0-9_]{1,15})(?![A-Za-z0-9_])/u',
            $textContent,
            $matches,
        );

        return array_values(array_unique($matches[1] ?? []));
    }

    /**
     * @return list<string>
     */
    private function extractLinks(
        DOMXPath $xpath,
        string $textContent,
        SocialPostUrlData $urlData,
        TwitterAuthorData $author,
    ): array {
        preg_match_all(
            '~https?://[^\s<]+~u',
            $textContent,
            $matches,
        );

        $links = $matches[0] ?? [];

        foreach (
            $xpath->query(
                '//*[@data-testid="tweetText"][1]//a[@href]',
            ) ?: [] as $linkNode
        ) {
            if (! $linkNode instanceof DOMElement) {
                continue;
            }

            $href = $this->normalizeString(
                $linkNode->getAttribute('href'),
            );

            if (
                $href !== null
                && str_starts_with($href, 'http')
            ) {
                $links[] = $href;
            }
        }

        $normalized = [];

        foreach ($links as $link) {
            $link = rtrim(
                html_entity_decode(
                    $link,
                    ENT_QUOTES | ENT_HTML5,
                    'UTF-8',
                ),
                '.,;:!?)]}»”\'',
            );

            if (
                filter_var($link, FILTER_VALIDATE_URL) === false
                || $link === $urlData->canonicalUrl
                || $link === $author->profileUrl
                || $this->isTwitterServiceLink($link)
            ) {
                continue;
            }

            $normalized[] = $link;
        }

        return $this->uniqueStable($normalized);
    }

    /**
     * @param  array<string, mixed>  $structuredPost
     */
    private function extractIsReply(array $structuredPost): bool
    {
        return $this->normalizeString(
            $structuredPost['isPartOf']['identifier']
            ?? $structuredPost['replyToUrl']
            ?? null,
        ) !== null;
    }

    /**
     * @param  array<string, mixed>  $structuredPost
     */
    private function extractIsQuotePost(array $structuredPost): bool
    {
        return $this->extractQuotedPostId($structuredPost) !== null;
    }

    /**
     * @param  array<string, mixed>  $structuredPost
     */
    private function extractQuotedPostId(
        array $structuredPost,
    ): ?string {
        $candidate = $this->normalizeString(
            $structuredPost['sharedContent']['identifier']
            ?? $structuredPost['quotedPost']['identifier']
            ?? null,
        );

        if ($candidate === null) {
            return null;
        }

        if (ctype_digit($candidate)) {
            return $candidate;
        }

        preg_match('~/status/(\d+)~', $candidate, $matches);

        return $matches[1] ?? null;
    }

    /**
     * @param  array<string, mixed>  $structuredPost
     */
    private function extractConversationId(
        array $structuredPost,
    ): ?string {
        $candidate = $this->normalizeString(
            $structuredPost['conversationId']
            ?? $structuredPost['conversation_id']
            ?? null,
        );

        return $candidate !== null && ctype_digit($candidate)
            ? $candidate
            : null;
    }

    private function extractHydratedAuthorId(
        DOMXPath $xpath,
        string $postId,
        string $username,
    ): ?string {
        foreach (
            $xpath->query(
                '//script[not(@type) or @type="application/json"]',
            ) ?: [] as $script
        ) {
            if (
                $script->textContent === ''
                || strlen($script->textContent)
                > self::MAX_HYDRATION_JSON_SIZE
            ) {
                continue;
            }

            try {
                $decoded = json_decode(
                    $script->textContent,
                    true,
                    128,
                    JSON_THROW_ON_ERROR,
                );
            } catch (JsonException) {
                continue;
            }

            $authorId = $this->findAuthorIdInHydration(
                value: $decoded,
                postId: $postId,
                username: $username,
            );

            if ($authorId !== null) {
                return $authorId;
            }
        }

        return null;
    }

    private function findAuthorIdInHydration(
        mixed $value,
        string $postId,
        string $username,
    ): ?string {
        if (! is_array($value)) {
            return null;
        }

        if ((string) ($value['rest_id'] ?? '') === $postId) {
            $userResult = $value['core']['user_results']['result']
                ?? null;

            $authorId = $this->extractTwitterUserId(
                user: $userResult,
                username: $username,
            );

            if ($authorId !== null) {
                return $authorId;
            }
        }

        foreach ($value as $item) {
            $authorId = $this->findAuthorIdInHydration(
                value: $item,
                postId: $postId,
                username: $username,
            );

            if ($authorId !== null) {
                return $authorId;
            }
        }

        return null;
    }

    private function extractTwitterUserId(
        mixed $user,
        string $username,
    ): ?string {
        if (! is_array($user)) {
            return null;
        }

        while (is_array($user['result'] ?? null)) {
            $user = $user['result'];
        }

        $screenName = $this->validUsername(
            $user['legacy']['screen_name']
            ?? $user['core']['screen_name']
            ?? null,
        );

        if (
            $screenName === null
            || strcasecmp($screenName, $username) !== 0
        ) {
            return null;
        }

        return $this->normalizeString(
            $user['rest_id']
            ?? $user['legacy']['id_str']
            ?? null,
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function findJsonObjects(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        if (isset($value['@type'])) {
            return [$value];
        }

        $objects = [];

        foreach ($value as $item) {
            $objects = [
                ...$objects,
                ...$this->findJsonObjects($item),
            ];
        }

        return $objects;
    }

    /**
     * @return list<string>
     */
    private function extractMediaUrls(mixed $value): array
    {
        if (is_string($value)) {
            return filter_var($value, FILTER_VALIDATE_URL) === false
                ? []
                : [$value];
        }

        if (! is_array($value)) {
            return [];
        }

        if (isset($value['url']) || isset($value['contentUrl'])) {
            $url = $this->normalizeString(
                $value['contentUrl'] ?? $value['url'],
            );

            return $url !== null
            && filter_var($url, FILTER_VALIDATE_URL) !== false
                ? [$url]
                : [];
        }

        $urls = [];

        foreach ($value as $item) {
            $urls = [
                ...$urls,
                ...$this->extractMediaUrls($item),
            ];
        }

        return $this->uniqueStable($urls);
    }

    /**
     * @return array{string|null, string|null}
     */
    private function extractAuthorFromTitle(
        ?string $title,
    ): array {
        if (
            $title !== null
            && preg_match(
                '/^(.*?)\s+\(@?([A-Za-z0-9_]+)\)\s+(?:on X|on Twitter)/u',
                $title,
                $matches,
            ) === 1
        ) {
            return [
                $this->normalizeString($matches[1]),
                $matches[2],
            ];
        }

        return [null, null];
    }

    private function meta(
        DOMXPath $xpath,
        string $attribute,
        string $value,
    ): ?string {
        return $this->attribute(
            $xpath,
            sprintf(
                '//meta[@%s="%s"][1]',
                $attribute,
                $value,
            ),
            'content',
        );
    }

    private function attribute(
        DOMXPath $xpath,
        string $query,
        string $attribute,
    ): ?string {
        $node = $xpath->query($query)?->item(0);

        return $node instanceof DOMElement
            ? $this->normalizeString(
                $node->getAttribute($attribute),
            )
            : null;
    }

    private function nodeText(
        DOMXPath $xpath,
        string $query,
    ): ?string {
        return $this->normalizeString(
            $xpath->query($query)?->item(0)?->textContent,
        );
    }

    private function normalizeString(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim(
            html_entity_decode(
                $value,
                ENT_QUOTES | ENT_HTML5,
                'UTF-8',
            ),
        );

        return $value === '' ? null : $value;
    }

    private function normalizeText(mixed $value): ?string
    {
        $value = $this->normalizeString($value);

        if ($value === null) {
            return null;
        }

        $value = str_replace(
            ["\r\n", "\r"],
            "\n",
            $value,
        );

        $lines = array_map(
            static fn (string $line): string => trim(
                (string) preg_replace(
                    '/[\t ]+/u',
                    ' ',
                    $line,
                ),
            ),
            explode("\n", $value),
        );

        return trim(
            (string) preg_replace(
                '/\n{3,}/',
                "\n\n",
                implode("\n", $lines),
            ),
        );
    }

    private function validUsername(mixed $value): ?string
    {
        $value = $this->normalizeString($value);
        $value = $value === null
            ? null
            : ltrim($value, '@');

        return $value !== null
        && preg_match(
            '/^[A-Za-z0-9_]{1,15}$/',
            $value,
        ) === 1
            ? $value
            : null;
    }

    private function toDate(mixed $value): ?DateTimeImmutable
    {
        $value = $this->normalizeString($value);

        if ($value === null) {
            return null;
        }

        try {
            return new DateTimeImmutable($value);
        } catch (\Exception) {
            return null;
        }
    }

    private function toInteger(?string $value): ?int
    {
        return $value !== null && ctype_digit($value)
            ? (int) $value
            : null;
    }

    private function isTwitterServiceLink(string $url): bool
    {
        $host = strtolower(
            (string) parse_url($url, PHP_URL_HOST),
        );

        return in_array(
            $host,
            [
                'x.com',
                'www.x.com',
                'twitter.com',
                'www.twitter.com',
            ],
            true,
        );
    }

    /**
     * @param  list<string>  $values
     * @return list<string>
     */
    private function uniqueStable(array $values): array
    {
        return array_values(array_unique($values));
    }
}
