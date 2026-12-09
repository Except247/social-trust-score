<?php

declare(strict_types=1);

namespace App\Domain\Social\Exceptions\TwitterHtml;

final class TwitterHtmlPostNotFoundException extends TwitterHtmlException
{
    public function __construct()
    {
        parent::__construct('The requested X post was not found or was deleted.');
    }

    public function httpStatus(): int
    {
        return 404;
    }
}
