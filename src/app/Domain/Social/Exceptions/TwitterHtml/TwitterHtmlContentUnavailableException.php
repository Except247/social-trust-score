<?php

declare(strict_types=1);

namespace App\Domain\Social\Exceptions\TwitterHtml;

final class TwitterHtmlContentUnavailableException extends TwitterHtmlException
{
    public function __construct()
    {
        parent::__construct('X did not provide post data in the server HTML page. The post may require authentication or load only through JavaScript.');
    }

    public function httpStatus(): int
    {
        return 422;
    }
}
