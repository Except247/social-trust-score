<?php

declare(strict_types=1);

namespace Tests\Unit\Services\Social;

use App\Domain\Social\Enums\SocialPlatformType;
use App\Domain\Social\Exceptions\UnsupportedSocialSourceUrl;
use App\Services\Social\SocialRouterService;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class SocialRouterServiceTest extends TestCase
{
    #[DataProvider('supportedUrlsProvider')]
    public function test_detects_supported_platform(string $url, SocialPlatformType $expected): void
    {
        $service = new SocialRouterService();

        $this->assertSame(
            $expected,
            $service->detect($url)
        );
    }

    public static function supportedUrlsProvider(): array
    {
        return [
            'x domain' => [
                'https://x.com/user/status/123',
                SocialPlatformType::Twitter,
            ],
            'legacy twitter domain' => [
                'https://twitter.com/user/status/123',
                SocialPlatformType::Twitter,
            ],
            'www prefix' => [
                'https://www.x.com/user/status/123',
                SocialPlatformType::Twitter,
            ],
            'uppercase domain' => [
                'https://X.COM/user/status/123',
                SocialPlatformType::Twitter,
            ],
            'trailing slash' => [
                'https://x.com/user/status/123/',
                SocialPlatformType::Twitter,
            ],
            'query parameters' => [
                'https://x.com/user/status/123?s=20',
                SocialPlatformType::Twitter,
            ],
        ];
    }

    #[DataProvider('unsupportedUrlsProvider')]
    public function test_rejects_unsupported_url(string $url): void
    {
        $service = new SocialRouterService();

        $this->expectException(UnsupportedSocialSourceUrl::class);

        $service->detect($url);
    }

    public static function unsupportedUrlsProvider(): array
    {
        return [
            'empty string' => [''],
            'missing path' => ['https://x.com'],
            'profile url' => ['https://x.com/user'],
            'missing id' => ['https://x.com/user/status/'],
            'incorrect id' => ['https://x.com/user/status/abc'],
            'incorrect platform' => ['https://example.com/user/status/123'],
            'platform imitation' => ['https://x.com.example.com/user/status/123'],
            'unexpected path suffix' => ['https://x.com/user/status/123/unknown'],
        ];
    }
}
