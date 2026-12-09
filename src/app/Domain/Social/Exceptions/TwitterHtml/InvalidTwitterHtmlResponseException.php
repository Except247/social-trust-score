<?php

declare(strict_types=1);

namespace App\Domain\Social\Exceptions\TwitterHtml;

final class InvalidTwitterHtmlResponseException extends TwitterHtmlException
{
    public function __construct()
    {
        parent::__construct('X returned an invalid HTML response for the requested post.');
    }

    public function httpStatus(): int
    {
        return 422;
    }
}
