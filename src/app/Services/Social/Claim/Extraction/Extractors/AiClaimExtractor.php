<?php

declare(strict_types=1);

namespace App\Services\Social\Claim\Extraction\Extractors;

use App\Data\Ai\LanguageModelRequest;
use App\Data\Social\PostAnalysis\SocialClaimExtractedData;
use App\Domain\Claims\Contracts\ClaimExtractorInterface;
use App\Services\Ai\Contracts\LanguageModelClientInterface;
use JsonException;
use UnexpectedValueException;

final readonly class AiClaimExtractor implements ClaimExtractorInterface
{
    public function __construct(
        private LanguageModelClientInterface $languageModel,
    ) {}

    public function name(): string
    {
        return 'ai';
    }

    public function version(): string
    {
        return '1.0';
    }

    /**
     * @return list<SocialClaimExtractedData>
     *
     * @throws JsonException
     */
    public function extract(string $text): array
    {
        $response = $this->languageModel->generate(
            new LanguageModelRequest(
                prompt: $text,
                systemPrompt: $this->systemPrompt(),
            ),
        );

        $data = json_decode(
            $response->content,
            true,
            flags: JSON_THROW_ON_ERROR,
        );

        if (! isset($data['claims']) || ! is_array($data['claims'])) {
            throw new UnexpectedValueException(
                'Claim extraction response must contain a "claims" array.',
            );
        }

        $claims = [];

        foreach ($data['claims'] as $claim) {
            if (
                ! is_array($claim)
                || ! isset($claim['text'])
                || ! is_string($claim['text'])
            ) {
                throw new UnexpectedValueException(
                    'Each extracted claim must contain a string "text" field.',
                );
            }

            $claims[] = new SocialClaimExtractedData(
                textClaim: trim($claim['text']),
                normalizedClaim: trim($claim['normalized']),
                subject: trim($claim['subject']),
            );
        }

        return $claims;
    }

    private function systemPrompt(): string
    {
        return <<<'PROMPT'
You extract verifiable claims from text.

A claim is a statement that can potentially be evaluated as true or false.

For each claim return:

- "text":
  The original wording from the provided text.
  Preserve the wording as closely as possible.
  Do not replace pronouns or contextual references here.

- "normalized":
  A self-contained version of the same claim.
  Resolve pronouns, references such as "the update", "it", "they",
  and other context-dependent expressions when the context makes
  their meaning clear.
  Do not add facts that are not present or clearly implied by the text.

- "subject":
  The broad primary entity or topic that the claim belongs to.

  Prefer the stable canonical entity name, such as a game, company,
  product, organization, person, or project.

  Do not include version numbers, patch numbers, dates,
  release phases, update identifiers, or other temporary qualifiers.

  Examples:
  "Genshin Impact Version 7.2 will release in October."
  -> "Genshin Impact"

  "Windows 11 version 26H2 will introduce a new feature."
  -> "Windows 11"

  "OpenAI GPT-6 will be released next year."
  -> "OpenAI"

Do not extract:
- opinions;
- emotions;
- questions;
- greetings;
- commands;
- purely subjective statements.

Split independent claims into separate items.

Return only valid JSON using exactly this structure:

{
    "claims": [
        {
            "text": "original claim text",
            "normalized": "self-contained normalized claim",
            "subject": "primary subject"
        }
    ]
}

If the text contains no verifiable claims, return:

{
    "claims": []
}
PROMPT;
    }
}
