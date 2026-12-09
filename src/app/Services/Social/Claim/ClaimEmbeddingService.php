<?php

declare(strict_types=1);

namespace App\Services\Social\Claim;

use Laravel\Ai\Embeddings;
use Laravel\Ai\Enums\Lab;
use Laravel\Ai\Exceptions\FailoverableException;

final readonly class ClaimEmbeddingService
{
    /**
     * @return list<float>
     *
     * @throws FailoverableException
     */
    public function generate(string $normalizedClaim): array
    {
        $response = Embeddings::for([
            $normalizedClaim,
        ])
            ->dimensions(1536)
            ->generate(
                Lab::OpenAI,
                'text-embedding-3-small',
            );

        return $response->embeddings[0];
    }
}
