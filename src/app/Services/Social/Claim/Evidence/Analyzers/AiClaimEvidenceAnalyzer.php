<?php

declare(strict_types=1);

namespace App\Services\Social\Claim\Evidence\Analyzers;

use App\Data\Ai\LanguageModelRequest;
use App\Data\Claims\ClaimEvidenceAnalysisData;
use App\Domain\Claims\Contracts\ClaimEvidenceAnalyzerInterface;
use App\Domain\Claims\Enums\ClaimEvidenceRelation;
use App\Models\Claim;
use App\Services\Ai\Contracts\LanguageModelClientInterface;
use Illuminate\Database\Eloquent\Collection;
use JsonException;
use UnexpectedValueException;

final readonly class AiClaimEvidenceAnalyzer implements ClaimEvidenceAnalyzerInterface
{
    public function __construct(
        private LanguageModelClientInterface $languageModel,
    ) {}

    /**
     * @param Collection<int, Claim> $evidenceCandidates
     *
     * @return list<ClaimEvidenceAnalysisData>
     *
     * @throws JsonException
     */
    public function analyze(
        Claim $claim,
        Collection $evidenceCandidates,
    ): array {
        $response = $this->languageModel->generate(
            new LanguageModelRequest(
                prompt: $this->buildPrompt(
                    claim: $claim,
                    evidenceCandidates: $evidenceCandidates,
                ),
                systemPrompt: $this->systemPrompt(),
            ),
        );

        $data = json_decode(
            $response->content,
            true,
            flags: JSON_THROW_ON_ERROR,
        );

        return $this->parseResponse(
            data: $data,
            evidenceCandidates: $evidenceCandidates,
        );
    }

    /**
     * @param Collection<int, Claim> $evidenceCandidates
     */
    private function buildPrompt(
        Claim $claim,
        Collection $evidenceCandidates,
    ): string {
        $evidenceList = $evidenceCandidates
            ->map(
                static fn (Claim $evidence): array => [
                    'id' => $evidence->id,
                    'text' => $evidence->normalized_text,
                ],
            )
            ->values()
            ->all();

        $payload = [
            'claim' => $claim->normalized_text,
            'evidence' => $evidenceList,
        ];

        return json_encode(
            $payload,
            JSON_UNESCAPED_UNICODE
            | JSON_UNESCAPED_SLASHES
            | JSON_THROW_ON_ERROR,
        );
    }

    /**
     * @param array<string, mixed> $data
     * @param Collection<int, Claim> $evidenceCandidates
     *
     * @return list<ClaimEvidenceAnalysisData>
     */
    private function parseResponse(
        array $data,
        Collection $evidenceCandidates,
    ): array {
        if (
            ! isset($data['results'])
            || ! is_array($data['results'])
        ) {
            throw new UnexpectedValueException(
                'Evidence analysis response must contain a "results" array.',
            );
        }

        $expectedIds = $evidenceCandidates
            ->modelKeys();

        $results = [];

        foreach ($data['results'] as $result) {
            if (
                ! is_array($result)
                || ! isset($result['evidence_id'], $result['relation'])
            ) {
                throw new UnexpectedValueException(
                    'Each evidence analysis result must contain "evidence_id" and "relation".',
                );
            }

            $evidenceId = (int) $result['evidence_id'];

            if (! in_array($evidenceId, $expectedIds, true)) {
                throw new UnexpectedValueException(
                    "Unexpected evidence ID [{$evidenceId}].",
                );
            }

            $results[] = new ClaimEvidenceAnalysisData(
                evidenceClaimId: $evidenceId,
                relation: ClaimEvidenceRelation::from(
                    $result['relation'],
                ),
                confidence: isset($result['confidence'])
                    ? (float) $result['confidence']
                    : null,
                explanation: isset($result['explanation'])
                    ? trim((string) $result['explanation'])
                    : null,
            );
        }

        return $results;
    }

    private function systemPrompt(): string
    {
        return <<<'PROMPT'
You evaluate evidence statements against a target factual claim.

For each evidence statement, determine its relationship to the target claim.

Allowed relations:

- "supports":
  The evidence provides information that supports the target claim.

- "contradicts":
  The evidence provides information that is logically incompatible
  with the target claim. Use this only when both statements cannot
  reasonably be true at the same time in the same context.

- "insufficient":
  The evidence does not provide enough information to either support
  or contradict the target claim.

Rules:

1. Evaluate each evidence statement independently.
2. Use only information contained in the target claim and evidence.
3. Do not use outside knowledge.
4. Do not infer facts that are not stated or logically implied.
5. Semantic similarity does not mean support.
6. Absence of confirmation does not mean contradiction.
7. Different entities, dates, versions, quantities, or events do not
   automatically mean contradiction.
8. If both statements can reasonably be true at the same time,
   the evidence does not contradict the claim.
9. If the relationship is ambiguous, use "insufficient".
10. Return exactly one result for each provided evidence ID.
11. Preserve the provided evidence IDs exactly.

Return only valid JSON using exactly this structure:

{
    "results": [
        {
            "evidence_id": 1,
            "relation": "supports",
            "confidence": 0.95,
            "explanation": "Short explanation of the relationship."
        }
    ]
}
PROMPT;
    }
}
