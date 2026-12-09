<?php

declare(strict_types=1);

namespace App\Domain\Social\Exceptions\TwitterHtml;

final class TwitterHtmlResponseTooLargeException extends TwitterHtmlException
{
    public function __construct()
    {
        parent::__construct('The X HTML response exceeded the configured safe size limit.');
    }

    public function httpStatus(): int
    {
        return 413;
    }
}
