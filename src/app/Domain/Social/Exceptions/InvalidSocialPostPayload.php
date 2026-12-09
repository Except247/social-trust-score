<?php

declare(strict_types=1);

namespace App\Domain\Social\Exceptions;

use DomainException;

final class InvalidSocialPostPayload extends DomainException
{
    public static function missing(string $field): self
    {
        return new self(sprintf('Required Twitter post field "%s" is missing.', $field));
    }

    public static function invalidType(string $field, string $expected): self
    {
        return new self(sprintf('Twitter post field "%s" must be %s.', $field, $expected));
    }

    public static function identifierMismatch(string $payloadId, string $rawId): self
    {
        return new self(sprintf('Twitter payload ID "%s" does not match raw post ID "%s".', $payloadId, $rawId));
    }

    public static function unsupportedPlatform(string $platform): self
    {
        return new self(sprintf('Twitter parser does not support platform "%s".', $platform));
    }

    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
