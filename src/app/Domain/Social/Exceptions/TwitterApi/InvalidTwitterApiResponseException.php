<?php

declare(strict_types=1);

namespace App\Domain\Social\Exceptions\TwitterApi;

final class InvalidTwitterApiResponseException extends TwitterApiException
{
    public function __construct()
    {
        parent::__construct('X API returned a response that does not match the expected post format.');
    }

    public function httpStatus(): int
    {
        return 422;
    }
}
