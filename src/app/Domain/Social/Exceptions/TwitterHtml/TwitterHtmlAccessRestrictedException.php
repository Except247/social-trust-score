<?php

declare(strict_types=1);

namespace App\Domain\Social\Exceptions\TwitterHtml;

final class TwitterHtmlAccessRestrictedException extends TwitterHtmlException
{
    public function __construct()
    {
        parent::__construct('X did not expose this post in public HTML. It may require authentication or belong to a protected account.');
    }

    public function httpStatus(): int
    {
        return 422;
    }
}
