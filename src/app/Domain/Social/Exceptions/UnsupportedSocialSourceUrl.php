<?php

declare(strict_types=1);

namespace App\Domain\Social\Exceptions;

use DomainException;

final class UnsupportedSocialSourceUrl extends DomainException
{
    public static function forUrl(string $url): self
    {
        return new self(sprintf('URL "%s" is not a supported Twitter/X post URL.', $url));
    }
}
