<?php

namespace App\Domain\Social\Contracts;

use App\Data\Social\SocialPostData;

interface SocialPostParserInterface
{
    public function parse(string $url): SocialPostData;
}
