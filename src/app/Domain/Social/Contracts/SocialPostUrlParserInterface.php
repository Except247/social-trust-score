<?php

namespace App\Domain\Social\Contracts;

use App\Data\Social\SocialPostUrlData;

interface SocialPostUrlParserInterface
{
    public function supports(string $url): bool;

    public function parse(string $url): SocialPostUrlData;
}
