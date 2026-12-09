<?php

declare(strict_types=1);

namespace App\Services\Social\Parsers\Twitter;

use App\Data\Social\ParsedData\Twitter\TwitterAuthorData;
use App\Domain\Social\Exceptions\TwitterHtml\InvalidTwitterHtmlResponseException;
use App\Domain\Social\Exceptions\TwitterHtml\TwitterHtmlAccessRestrictedException;
use App\Domain\Social\Exceptions\TwitterHtml\TwitterHtmlException;
use App\Domain\Social\Exceptions\TwitterHtml\TwitterHtmlPostNotFoundException;
use App\Domain\Social\Exceptions\TwitterHtml\TwitterHtmlRateLimitException;
use App\Domain\Social\Exceptions\TwitterHtml\TwitterHtmlResponseTooLargeException;
use App\Domain\Social\Exceptions\TwitterHtml\TwitterHtmlTransportException;
use App\Domain\Social\Exceptions\TwitterHtml\UnsupportedTwitterHtmlRedirectException;
use DateTimeImmutable;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use JsonException;

final readonly class TwitterAuthorHtmlParserService
{
    private const MAX_JSON_SIZE = 2_097_152;

    private const MAX_JSON_DEPTH = 128;

    public function __construct(
        private HttpFactory $http,
    ) {}

    public function parse(string $username, TwitterAuthorData $postAuthor): TwitterAuthorData
    {
        try {
            $html = $this->loadProfileHtml($username);
            $xpath = $this->createXPath($html);
            $this->validateProfilePageAccess($xpath);

            $profile = $this->mergeProfileSources(
                $this->extractMicrodataProfile($xpath, $username, $postAuthor->externalId),
                $this->extractProfileFromHydration($xpath, $username, $postAuthor->externalId),
                $this->extractStructuredProfile($xpath, $username, $postAuthor->externalId),
                $this->extractOpenGraphProfile($xpath, $username),
            );

            return $this->mergeAuthorData($postAuthor, $profile);
        } catch (TwitterHtmlException) {
            return $postAuthor;
        }
    }

    /** @return array<string, mixed>|null */
    private function extractMicrodataProfile(DOMXPath $xpath, string $expectedUsername, ?string $expectedExternalId): ?array
    {
        $profilePage = $this->findMicrodataScope($xpath, null, 'ProfilePage');
        if ($profilePage === null) {
            return null;
        }

        $person = $this->findMicrodataScope($xpath, $profilePage, 'Person', 'mainEntity');
        if ($person === null) {
            return null;
        }

        $username = $this->extractMicrodataUsername(
            xpath: $xpath,
            person: $person,
        );
        $expectedUsername = ltrim($expectedUsername, '@');
        $externalId = $this->extractMicrodataValue($xpath, $person, 'identifier', true);

        if ($username === '' || strcasecmp($username, $expectedUsername) !== 0
            || ($expectedExternalId !== null && $externalId !== null && ! hash_equals($expectedExternalId, $externalId))) {
            return null;
        }

        $image = $this->findMicrodataScope($xpath, $person, 'ImageObject', 'image');
        $sameAs = $this->extractExternalUrl([
            $this->extractMicrodataValue($xpath, $person, 'sameAs', true),
        ]);
        $relatedLink = $this->extractExternalUrl([
            $this->extractMicrodataValue($xpath, $person, 'relatedLink', true),
        ]);

        return [
            'externalId' => $externalId,
            'username' => $username,
            'displayName' => $this->extractMicrodataValue($xpath, $person, 'name', true),
            'profileUrl' => $this->profileUrl(
                $this->extractMicrodataValue($xpath, $person, 'url', true),
                $username,
            ),
            'websiteUrl' => $sameAs ?? $relatedLink,
            'description' => $this->extractMicrodataValue($xpath, $person, 'description', true),
            'location' => $this->extractNestedMicrodataValue($xpath, $person, 'homeLocation', 'name'),
            'avatarUrl' => $image === null ? null : (
                $this->extractMicrodataValue($xpath, $image, 'contentUrl', true)
                ?? $this->extractMicrodataValue($xpath, $image, 'thumbnailUrl', true)
            ),
            'bannerUrl' => $this->extractProfileBannerUrl($xpath),
            'registeredAt' => $this->extractRegisteredAt(
                $this->extractMicrodataValue($xpath, $profilePage, 'dateCreated', true),
            ),
            ...$this->extractMicrodataStatistics($xpath, $person),
        ];
    }

    private function findMicrodataScope(
        DOMXPath $xpath,
        ?DOMNode $context,
        string $itemType,
        ?string $itemProp = null,
    ): ?DOMElement {
        $query = ($context === null ? '//*' : './/*').'[@itemscope and '
            .$this->caseInsensitiveAttributeEquals('itemtype', 'https://schema.org/'.$itemType);
        if ($itemProp !== null) {
            $query .= ' and '.$this->caseInsensitiveAttributeEquals('itemprop', $itemProp);
        }
        $query .= ']';

        foreach ($xpath->query($query, $context) ?: [] as $candidate) {
            if ($candidate instanceof DOMElement && ($context === null || $this->belongsDirectlyToScope($candidate, $context))) {
                return $candidate;
            }
        }

        return null;
    }

    private function extractMicrodataValue(
        DOMXPath $xpath,
        DOMElement $context,
        string $itemProp,
        bool $directOnly = false,
    ): ?string {
        $query = ($directOnly ? './*' : './/*').'['.$this->caseInsensitiveAttributeEquals('itemprop', $itemProp).'][1]';
        $node = $xpath->query($query, $context)?->item(0);
        if (! $node instanceof DOMElement) {
            return null;
        }

        return $this->nullableString(
            $node->hasAttribute('content') ? $node->getAttribute('content') : $node->textContent,
        );
    }

    private function extractMicrodataUsername(
        DOMXPath $xpath,
        DOMElement $person,
    ): ?string {
        $username = $this->extractMicrodataValue(
            xpath: $xpath,
            context: $person,
            itemProp: 'additionalName',
            directOnly: true,
        ) ?? $this->extractMicrodataValue(
            xpath: $xpath,
            context: $person,
            itemProp: 'alternateName',
            directOnly: true,
        );

        if ($username === null) {
            return null;
        }

        $username = ltrim(trim($username), '@');

        if (preg_match('/^[A-Za-z0-9_]{1,15}$/', $username) !== 1) {
            return null;
        }

        return $username;
    }

    private function extractNestedMicrodataValue(
        DOMXPath $xpath,
        DOMElement $context,
        string $scopeItemProp,
        string $valueItemProp,
    ): ?string {
        $scope = $this->findMicrodataScope($xpath, $context, 'Place', $scopeItemProp);

        return $scope === null ? null : $this->extractMicrodataValue($xpath, $scope, $valueItemProp, true);
    }

    /** @return array{followersCount: ?int, followingCount: ?int, postsCount: ?int} */
    private function extractMicrodataStatistics(DOMXPath $xpath, DOMElement $person): array
    {
        $result = ['followersCount' => null, 'followingCount' => null, 'postsCount' => null];
        $query = './/*[@itemscope and '.$this->caseInsensitiveAttributeEquals('itemtype', 'https://schema.org/InteractionCounter').']';

        foreach ($xpath->query($query, $person) ?: [] as $counter) {
            if (! $counter instanceof DOMElement || ! $this->belongsDirectlyToScope($counter, $person)) {
                continue;
            }

            $name = strtolower((string) $this->extractMicrodataValue($xpath, $counter, 'name', true));
            $type = strtolower(basename((string) parse_url(
                (string) $this->extractMicrodataValue($xpath, $counter, 'interactionType', true),
                PHP_URL_PATH,
            )));
            $count = $this->extractNullableCount(
                $this->extractMicrodataValue($xpath, $counter, 'userInteractionCount', true),
            );

            $field = match (true) {
                in_array($name, ['follows', 'followers'], true) => 'followersCount',
                in_array($name, ['following', 'friends'], true) => 'followingCount',
                $name === 'tweets', $type === 'writeaction' => 'postsCount',
                default => null,
            };
            if ($field !== null) {
                $result[$field] = $count;
            }
        }

        return $result;
    }

    private function extractProfileBannerUrl(DOMXPath $xpath): ?string
    {
        $twitterImage = $this->meta($xpath, 'name', 'twitter:image');
        if ($twitterImage !== null && str_contains(strtolower($twitterImage), '/profile_banners/')) {
            return $twitterImage;
        }

        foreach ($xpath->query('//link[@rel="preload" and @href]') ?: [] as $link) {
            if ($link instanceof DOMElement && str_contains(strtolower($link->getAttribute('href')), '/profile_banners/')) {
                return $this->nullableString($link->getAttribute('href'));
            }
        }

        return null;
    }

    /** @param list<string|null> $urls */
    private function extractExternalUrl(array $urls): ?string
    {
        foreach ($urls as $url) {
            $url = $this->nullableString($url);
            if ($url === null || filter_var($url, FILTER_VALIDATE_URL) === false) {
                continue;
            }
            $host = strtolower((string) parse_url($url, PHP_URL_HOST));
            $host = preg_replace('/^www\./', '', $host) ?? $host;
            if (! in_array($host, ['x.com', 'twitter.com', 't.co'], true)) {
                return $url;
            }
        }

        return null;
    }

    private function belongsDirectlyToScope(DOMElement $candidate, DOMNode $scope): bool
    {
        for ($parent = $candidate->parentNode; $parent !== null && $parent !== $scope; $parent = $parent->parentNode) {
            if ($parent instanceof DOMElement && $parent->hasAttribute('itemscope')) {
                return false;
            }
        }

        return $parent === $scope;
    }

    private function caseInsensitiveAttributeEquals(string $attribute, string $value): string
    {
        return sprintf(
            'translate(@%s, "ABCDEFGHIJKLMNOPQRSTUVWXYZ", "abcdefghijklmnopqrstuvwxyz")="%s"',
            $attribute,
            strtolower($value),
        );
    }

    private function loadProfileHtml(string $username): string
    {
        if (preg_match('/^[A-Za-z0-9_]{1,15}$/', $username) !== 1) {
            throw new InvalidTwitterHtmlResponseException;
        }

        try {
            $response = $this->http
                ->withHeaders([
                    'User-Agent' => (string) config('social.twitter_html.user_agent'),
                    'Accept' => 'text/html,application/xhtml+xml',
                    'Accept-Language' => 'en-US,en;q=0.9',
                    'Cache-Control' => 'no-cache',
                ])
                ->connectTimeout(max(1, (int) config('social.twitter_html.connect_timeout', 5)))
                ->timeout(max(1, (int) config('social.twitter_html.timeout', 15)))
                ->withOptions(['allow_redirects' => false])
                ->get('https://x.com/'.$username);
        } catch (ConnectionException) {
            throw new TwitterHtmlTransportException;
        }

        if ($response->redirect()) {
            throw new UnsupportedTwitterHtmlRedirectException;
        }

        match ($response->status()) {
            403, 404, 410 => throw new TwitterHtmlPostNotFoundException,
            429 => throw new TwitterHtmlRateLimitException,
            default => null,
        };

        if ($response->serverError()) {
            throw new TwitterHtmlTransportException;
        }

        if (! $response->successful()) {
            throw new InvalidTwitterHtmlResponseException;
        }

        $contentType = strtolower(trim(explode(';', $response->header('Content-Type'))[0]));
        if (! in_array($contentType, ['text/html', 'application/xhtml+xml'], true)) {
            throw new InvalidTwitterHtmlResponseException;
        }

        $html = $response->body();
        if (trim($html) === '') {
            throw new InvalidTwitterHtmlResponseException;
        }

        if (strlen($html) > (int) config('social.twitter_html.max_response_bytes', 2_097_152)) {
            throw new TwitterHtmlResponseTooLargeException;
        }

        return $html;
    }

    private function createXPath(string $html): DOMXPath
    {
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $loaded = $document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (! $loaded) {
            throw new InvalidTwitterHtmlResponseException;
        }

        return new DOMXPath($document);
    }

    private function validateProfilePageAccess(DOMXPath $xpath): void
    {
        $signals = strtolower(implode(' ', [
            $this->nodeText($xpath, '//title') ?? '',
            $this->meta($xpath, 'name', 'robots') ?? '',
            $this->meta($xpath, 'property', 'og:title') ?? '',
        ]));

        $login = preg_match_all('/\b(log in|sign in|create an account|protected account|age-restricted)\b/i', $signals);
        $challenge = preg_match_all('/\b(captcha|challenge|verify you are human|unusual activity|javascript is disabled)\b/i', $signals);

        if (($login + $challenge) >= 2) {
            throw new TwitterHtmlAccessRestrictedException;
        }
    }

    /** @return array<string, mixed>|null */
    private function extractProfileFromHydration(DOMXPath $xpath, string $username, ?string $externalId): ?array
    {
        foreach ($xpath->query('//script[not(@type) or @type="application/json"]') ?: [] as $script) {
            $json = trim($script->textContent);
            if ($json === '' || strlen($json) > self::MAX_JSON_SIZE) {
                continue;
            }

            try {
                $decoded = json_decode($json, true, self::MAX_JSON_DEPTH, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                continue;
            }

            $user = $this->findMatchingUser($decoded, $username, $externalId);
            if ($user !== null) {
                return $this->profileFromUser($user);
            }
        }

        return null;
    }

    /** @return array<string, mixed>|null */
    private function findMatchingUser(mixed $value, string $username, ?string $externalId, int $depth = 0): ?array
    {
        if (! is_array($value) || $depth > self::MAX_JSON_DEPTH) {
            return null;
        }

        $candidate = $value;
        while (is_array($candidate['result'] ?? null)) {
            $candidate = $candidate['result'];
        }

        $screenName = $this->nullableString($candidate['legacy']['screen_name'] ?? null);
        $restId = $this->nullableString($candidate['rest_id'] ?? null);
        if ($screenName !== null && strcasecmp($screenName, $username) === 0
            && ($externalId === null || $restId === null || hash_equals($externalId, $restId))) {
            return $candidate;
        }

        foreach ($value as $child) {
            if (($found = $this->findMatchingUser($child, $username, $externalId, $depth + 1)) !== null) {
                return $found;
            }
        }

        return null;
    }

    /** @param array<string, mixed> $user
     * @return array<string, mixed>
     */
    private function profileFromUser(array $user): array
    {
        $legacy = is_array($user['legacy'] ?? null) ? $user['legacy'] : [];

        return [
            'externalId' => $this->nullableString($user['rest_id'] ?? null),
            'username' => $this->nullableString($legacy['screen_name'] ?? null),
            'displayName' => $this->nullableString($legacy['name'] ?? null),
            'websiteUrl' => $this->extractWebsiteUrl($legacy),
            'description' => $this->nullableString($legacy['description'] ?? null),
            'location' => $this->nullableString($legacy['location'] ?? null),
            'avatarUrl' => $this->nullableString($legacy['profile_image_url_https'] ?? null),
            'bannerUrl' => $this->nullableString($legacy['profile_banner_url'] ?? null),
            'verified' => is_bool($legacy['verified'] ?? null) ? $legacy['verified'] : null,
            'protected' => is_bool($legacy['protected'] ?? null) ? $legacy['protected'] : null,
            'registeredAt' => $this->extractRegisteredAt($legacy['created_at'] ?? null),
            'followersCount' => $this->extractNullableCount($legacy['followers_count'] ?? null),
            'followingCount' => $this->extractNullableCount($legacy['friends_count'] ?? null),
            'postsCount' => $this->extractNullableCount($legacy['statuses_count'] ?? null),
            'likesCount' => $this->extractNullableCount($legacy['favourites_count'] ?? null),
            'mediaCount' => $this->extractNullableCount($legacy['media_count'] ?? null),
            'listedCount' => $this->extractNullableCount($legacy['listed_count'] ?? null),
        ];
    }

    /** @return array<string, mixed>|null */
    private function extractStructuredProfile(DOMXPath $xpath, string $username, ?string $externalId): ?array
    {
        foreach ($xpath->query('//script[@type="application/ld+json"]') ?: [] as $script) {
            if (strlen($script->textContent) > self::MAX_JSON_SIZE) {
                continue;
            }
            try {
                $data = json_decode($script->textContent, true, self::MAX_JSON_DEPTH, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                continue;
            }
            foreach ($this->findProfilePages($data) as $profilePage) {
                $profile = $this->profileFromProfilePage($profilePage, $username, $externalId);
                if ($profile !== null) {
                    return $profile;
                }
            }
        }

        return null;
    }

    /** @return list<array<string, mixed>> */
    private function findProfilePages(mixed $value, int $depth = 0): array
    {
        if (! is_array($value) || $depth > self::MAX_JSON_DEPTH) {
            return [];
        }

        $profiles = ($value['@type'] ?? null) === 'ProfilePage' ? [$value] : [];
        foreach ($value as $child) {
            if (is_array($child)) {
                array_push($profiles, ...$this->findProfilePages($child, $depth + 1));
            }
        }

        return $profiles;
    }

    /**
     * @param  array<string, mixed>  $profilePage
     * @return array<string, mixed>|null
     */
    private function profileFromProfilePage(array $profilePage, string $username, ?string $externalId): ?array
    {
        $person = $profilePage['mainEntity'] ?? null;
        if (! is_array($person) || ($person['@type'] ?? null) !== 'Person') {
            return null;
        }

        $profileUsername = ltrim((string) ($person['additionalName'] ?? ''), '@');
        $profileExternalId = $this->nullableString($person['identifier'] ?? null);
        if ($profileUsername === '' || strcasecmp($profileUsername, $username) !== 0
            || ($externalId !== null && $profileExternalId !== null && ! hash_equals($externalId, $profileExternalId))) {
            return null;
        }

        $image = is_array($person['image'] ?? null) ? $person['image'] : [];

        return [
            'externalId' => $profileExternalId,
            'username' => $profileUsername,
            'displayName' => $this->nullableString($person['name'] ?? null),
            'profileUrl' => $this->profileUrl($person['url'] ?? null, $profileUsername),
            'websiteUrl' => $this->extractExternalRelatedLink($profilePage['relatedLink'] ?? null),
            'description' => $this->nullableString($person['description'] ?? null),
            'location' => $this->nullableString($person['homeLocation']['name'] ?? null),
            'avatarUrl' => $this->nullableString($image['contentUrl'] ?? null)
                ?? $this->nullableString($image['thumbnailUrl'] ?? null),
            'registeredAt' => $this->extractRegisteredAt($profilePage['dateCreated'] ?? null),
            ...$this->extractInteractionStatistics($person['interactionStatistic'] ?? null),
        ];
    }

    private function profileUrl(mixed $value, string $username): string
    {
        $url = $this->nullableString($value);
        if ($url !== null && filter_var($url, FILTER_VALIDATE_URL) !== false) {
            $host = strtolower((string) parse_url($url, PHP_URL_HOST));
            $path = trim((string) parse_url($url, PHP_URL_PATH), '/');
            if (in_array($host, ['x.com', 'www.x.com', 'twitter.com', 'www.twitter.com'], true)
                && strcasecmp($path, $username) === 0) {
                return 'https://x.com/'.$username;
            }
        }

        return 'https://x.com/'.$username;
    }

    /** @return array{followersCount: ?int, followingCount: ?int, postsCount: ?int} */
    private function extractInteractionStatistics(mixed $statistics): array
    {
        $result = ['followersCount' => null, 'followingCount' => null, 'postsCount' => null];
        if (! is_array($statistics)) {
            return $result;
        }

        foreach ($statistics as $statistic) {
            if (! is_array($statistic)) {
                continue;
            }
            $count = $this->extractNullableCount($statistic['userInteractionCount'] ?? null);
            $name = strtolower((string) ($statistic['name'] ?? ''));
            $type = strtolower(basename((string) parse_url((string) ($statistic['interactionType'] ?? ''), PHP_URL_PATH)));

            $field = match (true) {
                $type === 'followaction', $name === 'follows' => 'followersCount',
                $type === 'subscribeaction', $name === 'friends' => 'followingCount',
                $type === 'writeaction', $name === 'tweets' => 'postsCount',
                default => null,
            };
            if ($field !== null) {
                $result[$field] = $count;
            }
        }

        return $result;
    }

    private function extractExternalRelatedLink(mixed $links): ?string
    {
        if (! is_array($links)) {
            return null;
        }

        foreach ($links as $link) {
            $url = $this->nullableString($link);
            if ($url === null || filter_var($url, FILTER_VALIDATE_URL) === false) {
                continue;
            }
            $host = strtolower((string) parse_url($url, PHP_URL_HOST));
            $host = preg_replace('/^www\./', '', $host) ?? $host;
            if (! in_array($host, ['x.com', 'twitter.com', 't.co'], true)) {
                return $url;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>|null  ...$sources
     * @return array<string, mixed>
     */
    private function mergeProfileSources(?array ...$sources): array
    {
        $merged = [];
        foreach ($sources as $source) {
            foreach ($source ?? [] as $field => $value) {
                if (! array_key_exists($field, $merged) && $value !== null) {
                    $merged[$field] = $value;
                }
            }
        }

        return $merged;
    }

    /** @return array<string, mixed>|null */
    private function extractOpenGraphProfile(DOMXPath $xpath, string $username): ?array
    {
        $title = $this->meta($xpath, 'property', 'og:title') ?? $this->meta($xpath, 'name', 'twitter:title');
        if ($title === null || preg_match('/\(@([A-Za-z0-9_]{1,15})\)/', $title, $matches) !== 1
            || strcasecmp($matches[1], $username) !== 0) {
            return null;
        }

        return [
            'username' => $matches[1],
            'displayName' => $this->nullableString(preg_replace('/\s*\(@[A-Za-z0-9_]{1,15}\).*$/', '', $title)),
            'description' => $this->meta($xpath, 'property', 'og:description') ?? $this->meta($xpath, 'name', 'twitter:description'),
            'avatarUrl' => $this->meta($xpath, 'property', 'og:image') ?? $this->meta($xpath, 'name', 'twitter:image'),
        ];
    }

    /** @param array<string, mixed> $legacy */
    private function extractWebsiteUrl(array $legacy): ?string
    {
        $urls = $legacy['entities']['url']['urls'] ?? null;
        if (! is_array($urls)) {
            return null;
        }
        foreach ($urls as $url) {
            if (! is_array($url)) {
                continue;
            }
            $expanded = $this->nullableString($url['expanded_url'] ?? null);
            if ($expanded !== null && filter_var($expanded, FILTER_VALIDATE_URL) !== false) {
                return $expanded;
            }
        }

        return null;
    }

    private function extractRegisteredAt(mixed $value): ?DateTimeImmutable
    {
        $value = $this->nullableString($value);
        if ($value === null) {
            return null;
        }
        try {
            return new DateTimeImmutable($value);
        } catch (\Exception) {
            return null;
        }
    }

    private function extractNullableCount(mixed $value): ?int
    {
        if (is_string($value) && preg_match('/^\d+$/', $value) === 1) {
            $value = (int) $value;
        }

        return is_int($value) && $value >= 0 ? $value : null;
    }

    /** @param array<string, mixed> $profile */
    private function mergeAuthorData(TwitterAuthorData $base, array $profile): TwitterAuthorData
    {
        $username = $this->nullableString($profile['username'] ?? null) ?? $base->username;
        $registeredAt = $profile['registeredAt'] ?? null;

        return new TwitterAuthorData(
            externalId: $this->nullableString($profile['externalId'] ?? null) ?? $base->externalId,
            username: $username,
            handle: '@'.$username,
            displayName: $this->nullableString($profile['displayName'] ?? null) ?? $base->displayName,
            profileUrl: $this->nullableString($profile['profileUrl'] ?? null) ?? 'https://x.com/'.$username,
            websiteUrl: $this->nullableString($profile['websiteUrl'] ?? null) ?? $base->websiteUrl,
            description: $this->nullableString($profile['description'] ?? null) ?? $base->description,
            location: $this->nullableString($profile['location'] ?? null) ?? $base->location,
            avatarUrl: $this->nullableString($profile['avatarUrl'] ?? null) ?? $base->avatarUrl,
            bannerUrl: $this->nullableString($profile['bannerUrl'] ?? null) ?? $base->bannerUrl,
            verified: is_bool($profile['verified'] ?? null) ? $profile['verified'] : $base->verified,
            official: $base->official,
            protected: is_bool($profile['protected'] ?? null) ? $profile['protected'] : $base->protected,
            registeredAt: $registeredAt instanceof DateTimeImmutable ? $registeredAt : $base->registeredAt,
            followersCount: is_int($profile['followersCount'] ?? null) ? $profile['followersCount'] : $base->followersCount,
            followingCount: is_int($profile['followingCount'] ?? null) ? $profile['followingCount'] : $base->followingCount,
            postsCount: is_int($profile['postsCount'] ?? null) ? $profile['postsCount'] : $base->postsCount,
        );
    }

    private function meta(DOMXPath $xpath, string $attribute, string $value): ?string
    {
        $node = $xpath->query(sprintf('//meta[@%s="%s"][1]', $attribute, $value))?->item(0);

        return $node instanceof DOMElement ? $this->nullableString($node->getAttribute('content')) : null;
    }

    private function nodeText(DOMXPath $xpath, string $query): ?string
    {
        return $this->nullableString($xpath->query($query)?->item(0)?->textContent);
    }

    private function nullableString(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $value = trim(html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8'));

        return $value === '' ? null : $value;
    }
}
