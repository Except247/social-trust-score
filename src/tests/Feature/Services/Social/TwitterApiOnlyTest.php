<?php

declare(strict_types=1);

namespace Tests\Feature\Services\Social;

use App\Domain\Social\Exceptions\TwitterApi\InvalidTwitterApiResponseException;
use App\Domain\Social\Exceptions\TwitterApi\TwitterApiAuthenticationException;
use App\Domain\Social\Exceptions\TwitterApi\TwitterApiConfigurationException;
use App\Domain\Social\Exceptions\TwitterApi\TwitterApiRateLimitException;
use App\Domain\Social\Exceptions\TwitterApi\TwitterApiTransportException;
use App\Domain\Social\Exceptions\TwitterApi\TwitterPostNotFoundException;
use App\Services\Social\Parsers\Twitter\TwitterApiParserService;
use App\Services\Social\Parsers\Twitter\TwitterHtmlParserService;
use App\Services\Social\Parsers\Twitter\TwitterPostParserService;
use App\Services\Social\Parsers\Twitter\TwitterUrlParserService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class TwitterApiOnlyTest extends TestCase
{
    private const URL = 'https://x.com/alice/status/123';

    private const API = 'https://api.x.com/2/tweets/123*';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.x.bearer_token' => 'fake-token']);
        $this->app->bind(TwitterHtmlParserService::class, fn () => self::fail('HTML must not be resolved'));
    }

    private function payload(): array
    {
        return [
            'data' => [
                'id' => '123', 'author_id' => '42', 'text' => 'Short #old',
                'entities' => ['hashtags' => [['tag' => 'old']]],
                'created_at' => '2026-01-02T03:04:05.000Z', 'lang' => 'en',
                'conversation_id' => '111',
                'referenced_tweets' => [['type' => 'quoted', 'id' => '90'], ['type' => 'replied_to', 'id' => '112']],
                'public_metrics' => ['like_count' => 0, 'impression_count' => 57],
            ],
            'includes' => ['users' => [
                ['id' => '77', 'username' => 'bob'],
                ['id' => '42', 'username' => 'alice', 'name' => 'Alice A', 'verified' => true],
            ]],
        ];
    }

    public function test_long_post_author_and_media_in_one_request(): void
    {
        $full = str_repeat("Длинный текст\n", 200).'#new @bob https://t.co/a';
        $payload = $this->payload();
        $payload['data']['note_tweet'] = [
            'text' => $full,
            'entities' => [
                'hashtags' => [['tag' => 'new']], 'mentions' => [['username' => 'bob']],
                'urls' => [['url' => 'https://t.co/a', 'expanded_url' => 'https://example.org/a']],
            ],
        ];
        $payload['data']['attachments']['media_keys'] = ['3_1', '7_2'];
        $payload['includes']['media'] = [
            ['media_key' => '7_2', 'type' => 'video', 'preview_image_url' => 'https://example.org/thumb.jpg',
                'variants' => [
                    ['content_type' => 'video/mp4', 'bit_rate' => 200, 'url' => 'https://example.org/high.mp4'],
                    ['content_type' => 'video/mp4', 'bit_rate' => 100, 'url' => 'https://example.org/low.mp4'],
                ]],
            ['media_key' => '3_1', 'type' => 'photo', 'url' => 'https://example.org/photo.jpg', 'width' => 800],
        ];
        Http::fake([self::API => Http::response($payload)]);

        $post = app(TwitterPostParserService::class)->parse(self::URL.'?s=20');

        Http::assertSentCount(1);
        Http::assertSent(function (Request $request) {
            self::assertSame('GET', $request->method());
            self::assertTrue($request->hasHeader('Authorization', 'Bearer fake-token'));
            $query = urldecode(parse_url($request->url(), PHP_URL_QUERY));
            foreach (['tweet.fields' => 'note_tweet', 'user.fields' => 'username', 'media.fields' => 'variants', 'expansions' => 'attachments.media_keys'] as $name => $value) {
                self::assertMatchesRegularExpression('/(?:^|&)'.preg_quote($name, '/').'=[^&]*'.preg_quote($value, '/').'/', $query);
            }
            self::assertStringContainsString('expansions=author_id,', $query);

            return true;
        });
        self::assertSame('123', $post->externalPostId);
        self::assertSame(self::URL, $post->url);
        self::assertSame($full, $post->textContent);
        self::assertSame('en', $post->language);
        self::assertSame('2026-01-02T03:04:05+00:00', $post->publishDate->format('c'));
        $details = $post->platformData;
        self::assertSame('42', $details->author->externalId);
        self::assertSame('@alice', $details->author->handle);
        self::assertSame('Alice A', $details->author->displayName);
        self::assertTrue($details->author->verified);
        self::assertSame(['new'], $details->hashtags);
        self::assertSame(['bob'], $details->mentions);
        self::assertSame(['https://example.org/a'], $details->links);
        self::assertTrue($details->isReply);
        self::assertTrue($details->isQuotePost);
        self::assertSame('90', $details->quotedPostId);
        self::assertSame('111', $details->conversationId);
        self::assertSame(0, $details->metrics->likes);
        self::assertSame(57, $details->metrics->views);
        self::assertNull($details->metrics->quotes);
        self::assertTrue($post->hasCompleteMedia);
        self::assertSame(['3_1', '7_2'], array_column($post->media, 'externalMediaId'));
        self::assertSame('image', $post->media[0]->type);
        self::assertSame('https://example.org/high.mp4', $post->media[1]->sourceUrl);
    }

    public function test_api_parser_accepts_url_data_for_text_only_post(): void
    {
        Http::fake([self::API => Http::response($this->payload())]);
        $url = app(TwitterUrlParserService::class)->parse(self::URL);
        $post = app(TwitterApiParserService::class)->parse($url);
        self::assertSame('Short #old', $post->textContent);
        self::assertSame(['old'], $post->hashtags);
        self::assertTrue($post->hasCompleteMedia);
        self::assertSame([], $post->media);
        Http::assertSentCount(1);
    }

    public function test_missing_media_and_video_preview_are_incomplete(): void
    {
        $payload = $this->payload();
        $payload['data']['attachments']['media_keys'] = ['3_1', '7_2'];
        $payload['includes']['media'] = [['media_key' => '7_2', 'type' => 'video', 'preview_image_url' => 'https://example.org/thumb.jpg']];
        Http::fake([self::API => Http::response($payload)]);
        $post = app(TwitterPostParserService::class)->parse(self::URL);
        self::assertFalse($post->hasCompleteMedia);
        self::assertSame([], $post->media);
        Http::assertSentCount(1);
    }

    public function test_missing_token_prevents_requests(): void
    {
        config(['services.x.bearer_token' => null]);
        Http::fake();
        $this->expectException(TwitterApiConfigurationException::class);
        try {
            app(TwitterPostParserService::class)->parse(self::URL);
        } finally {
            Http::assertNothingSent();
        }
    }

    public function test_connection_failure(): void
    {
        Http::fake([self::API => Http::failedConnection()]);
        $this->expectException(TwitterApiTransportException::class);
        app(TwitterPostParserService::class)->parse(self::URL);
    }

    #[DataProvider('errors')]
    public function test_api_error_reaches_controller(int $status, string $exception, array $payload = []): void
    {
        Http::fake([self::API => Http::response($payload, $status)]);
        $error = new $exception;
        $this->postJson('/api/sources/analyze', ['inputType' => 'url', 'url' => self::URL])
            ->assertStatus($error->httpStatus())
            ->assertExactJson(['message' => $error->getMessage()]);
        Http::assertSentCount(1);
    }

    public static function errors(): array
    {
        return [
            [401, TwitterApiAuthenticationException::class],
            [403, TwitterApiAuthenticationException::class],
            [429, TwitterApiRateLimitException::class],
            [404, TwitterPostNotFoundException::class],
            [503, TwitterApiTransportException::class],
            [200, TwitterPostNotFoundException::class, ['errors' => [['type' => 'https://api.x.com/2/problems/resource-not-found']]]],
            [200, InvalidTwitterApiResponseException::class, ['data' => ['id' => '999']]],
            [200, InvalidTwitterApiResponseException::class, ['data' => ['id' => '123', 'text' => 'x', 'author_id' => '42'], 'includes' => ['users' => []]]],
        ];
    }
}
