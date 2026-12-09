<?php

declare(strict_types=1);

namespace App\Domain\Social\Exceptions\TwitterHtml;

final class TwitterHtmlConfigurationException extends TwitterHtmlException
{
    public function __construct()
    {
        parent::__construct('Twitter HTML transport configuration is invalid.');
    }

    public function httpStatus(): int
    {
        return 503;
    }
}
