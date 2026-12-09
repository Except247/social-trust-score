<?php

namespace App\Providers;

use App\Domain\Social\Contracts\PublicHostResolverInterface;
use App\Domain\Social\Enums\SocialPlatformType;
use App\Services\Social\Parsers\SocialPostParserResolver;
use App\Services\Social\Parsers\Twitter\TwitterPostParserService;
use App\Services\Social\Security\NativePublicHostResolver;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;

final class SocialServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(PublicHostResolverInterface::class, NativePublicHostResolver::class);

        $this->registerPostParsers();
    }

    private function registerPostParsers(): void
    {
        $this->app->singleton(
            SocialPostParserResolver::class,
            static fn (Application $app): SocialPostParserResolver =>
            new SocialPostParserResolver([
                SocialPlatformType::Twitter->value => $app->make(TwitterPostParserService::class),
            ]),
        );
    }
}
