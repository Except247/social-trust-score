<?php

namespace App\Data\Ai;

final readonly class LanguageModelRequest
{
    public function __construct(
        public string $prompt,
        public ?string $systemPrompt = null,
        public ?string $model = null,
        public ?int $maxOutputTokens = null,
    ) {}
}
