<?php

declare(strict_types=1);

namespace App\Domain\Social\Exceptions\TwitterHtml;

final class TwitterHtmlTransportException extends TwitterHtmlException
{
    public function __construct()
    {
        parent::__construct('The public X HTML page is temporarily unavailable.');
    }

    public function httpStatus(): int
    {
        return 503;
    }
}
