<?php

namespace App\Services\Social\Claim\Evidence;

use App\Models\Claim;
use Illuminate\Database\Eloquent\Collection;
use InvalidArgumentException;

final readonly class ClaimEvidenceSearchService
{
    private const float MIN_SIMILARITY = 0.75;
    private const int LIMIT = 20;

    /**
     * @return Collection<int, Claim>
     */
    public function search(Claim $claim): Collection
    {
        $embedding = $claim->embedding;

        if (
            ! is_array($embedding)
            || $embedding === []
        ) {
            throw new InvalidArgumentException(
                'Claim embedding is required for evidence search.',
            );
        }

        $query = Claim::query()
            ->whereKeyNot($claim->getKey());

        if ($claim->subject_id !== null) {
            $query->where(
                'subject_id',
                $claim->subject_id,
            );
        }

        return $query
            ->whereVectorSimilarTo(
                column: 'embedding',
                vector: $embedding,
                minSimilarity: self::MIN_SIMILARITY,
            )
            ->limit(self::LIMIT)
            ->get();
    }
}
