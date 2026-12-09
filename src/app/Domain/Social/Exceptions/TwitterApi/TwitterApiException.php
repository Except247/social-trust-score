<?php

declare(strict_types=1);

namespace App\Domain\Social\Exceptions\TwitterApi;

use DomainException;

abstract class TwitterApiException extends DomainException
{
    abstract public function httpStatus(): int;
}
