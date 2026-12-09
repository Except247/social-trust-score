<?php

namespace App\Data\Ai;

final readonly class LanguageModelResponse
{
    public function __construct(
        public string $content,
        public string $model,
        public ?int $inputTokens = null,
        public ?int $outputTokens = null,
    ) {}
}
