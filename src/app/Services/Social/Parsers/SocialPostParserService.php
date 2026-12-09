<?php

namespace App\Services\Social\Parsers;

use App\Data\Social\SocialPostData;
use App\Domain\Social\Enums\SocialPlatformType;

class SocialPostParserService
{
    public function __construct(
        private SocialPostParserResolver $resolver,
    ) {}

    public function parse(string $url, SocialPlatformType $socialPlatformType): SocialPostData
    {
        $parser = $this->resolver->resolve($socialPlatformType);

        return $parser->parse($url);
    }
}
