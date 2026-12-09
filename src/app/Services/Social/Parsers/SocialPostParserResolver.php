<?php

namespace App\Services\Social\Parsers;

use App\Domain\Social\Contracts\SocialPostParserInterface;
use App\Domain\Social\Enums\SocialPlatformType;
use InvalidArgumentException;

final readonly class SocialPostParserResolver
{
    /**
     * @param array<string, SocialPostParserInterface> $parsers
     */
    public function __construct(
        private array $parsers,
    ) {}

    public function resolve(SocialPlatformType $platform,): SocialPostParserInterface
    {
        return $this->parsers[$platform->value]
            ?? throw new InvalidArgumentException(
                sprintf(
                    'Parser for platform "%s" is not registered.',
                    $platform->value,
                ),
            );
    }
}
