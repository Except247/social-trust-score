<?php

namespace App\Services\Ai\Contracts;

use App\Data\Ai\LanguageModelRequest;
use App\Data\Ai\LanguageModelResponse;

interface LanguageModelClientInterface
{
    public function generate(LanguageModelRequest $request): LanguageModelResponse;
}
