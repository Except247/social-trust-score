<?php

declare(strict_types=1);

namespace App\Domain\Social\Exceptions\TwitterApi;

final class TwitterApiRateLimitException extends TwitterApiException
{
    public function __construct()
    {
        parent::__construct('X API rate limit has been reached. Try again later.');
    }

    public function httpStatus(): int
    {
        return 429;
    }
}
