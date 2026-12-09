<?php

declare(strict_types=1);

namespace App\Domain\Social\Exceptions\TwitterHtml;

use DomainException;

abstract class TwitterHtmlException extends DomainException
{
    abstract public function httpStatus(): int;
}
