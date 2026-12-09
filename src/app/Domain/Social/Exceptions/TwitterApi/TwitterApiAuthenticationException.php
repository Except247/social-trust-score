<?php

declare(strict_types=1);

namespace App\Domain\Social\Exceptions\TwitterApi;

final class TwitterApiAuthenticationException extends TwitterApiException
{
    public function __construct()
    {
        parent::__construct('X API rejected the configured credentials.');
    }

    public function httpStatus(): int
    {
        return 503;
    }
}
