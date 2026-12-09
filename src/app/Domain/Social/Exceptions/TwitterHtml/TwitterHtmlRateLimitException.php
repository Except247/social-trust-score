<?php

declare(strict_types=1);

namespace App\Domain\Social\Exceptions\TwitterHtml;

final class TwitterHtmlRateLimitException extends TwitterHtmlException
{
    public function __construct()
    {
        parent::__construct('X rate-limited public HTML requests. Try again later.');
    }

    public function httpStatus(): int
    {
        return 429;
    }
}
