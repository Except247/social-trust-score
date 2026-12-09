<?php

namespace App\Providers;

use App\Services\Ai\Contracts\LanguageModelClientInterface;
use App\Services\Ai\OpenAi\OpenAiClient;
use Illuminate\Support\ServiceProvider;

final class AiServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(
            LanguageModelClientInterface::class,
            OpenAiClient::class,
        );
    }
}
