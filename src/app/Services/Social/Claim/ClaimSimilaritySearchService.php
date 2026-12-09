<?php

declare(strict_types=1);

namespace App\Services\Social\Claim;

use App\Models\Claim;

final readonly class ClaimSimilaritySearchService
{
    private const float MIN_SIMILARITY = 0.95;

    /**
     * @param list<float> $embedding
     */
    public function findSimilar(
        array $embedding,
        int $subjectId,
    ): ?Claim {
        return Claim::query()
            ->where('subject_id', $subjectId)
            ->whereVectorSimilarTo(
                column: 'embedding',
                vector: $embedding,
                minSimilarity: self::MIN_SIMILARITY,
            )
            ->first();
    }
}
