<?php

declare(strict_types=1);

namespace App\Domain\Social\Exceptions\TwitterHtml;

final class UnsupportedTwitterHtmlRedirectException extends TwitterHtmlException
{
    public function __construct()
    {
        parent::__construct('X redirected the request to an unsupported location.');
    }

    public function httpStatus(): int
    {
        return 422;
    }
}
