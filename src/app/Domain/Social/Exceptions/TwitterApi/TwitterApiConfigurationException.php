<?php

declare(strict_types=1);

namespace App\Domain\Social\Exceptions\TwitterApi;

final class TwitterApiConfigurationException extends TwitterApiException
{
    public static function missingBearerToken(): self
    {
        return new self('X API is not configured: bearer token is missing.');
    }

    public function httpStatus(): int
    {
        return 503;
    }
}
