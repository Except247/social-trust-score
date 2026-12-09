<?php

declare(strict_types=1);

namespace App\Domain\Social\Exceptions\TwitterApi;

final class TwitterPostNotFoundException extends TwitterApiException
{
    public function __construct()
    {
        parent::__construct('The requested X post was not found or is unavailable.');
    }

    public function httpStatus(): int
    {
        return 404;
    }
}
