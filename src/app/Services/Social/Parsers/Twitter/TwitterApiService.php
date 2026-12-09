<?php

declare(strict_types=1);

namespace App\Services\Social\Parsers\Twitter;

use Illuminate\Http\Client\Factory as HttpFactory;
use RuntimeException;

final readonly class TwitterApiService
{
    public function __construct(
        private HttpFactory $http,
    ) {}

    public function findUserIdByUsername(string $username): ?string
    {
        $token = config('services.x.bearer_token');

        if (! is_string($token) || $token === '') {
            throw new RuntimeException(
                'X API Bearer Token is not configured.',
            );
        }

        $response = $this->http
            ->withToken($token)
            ->acceptJson()
            ->get(
                'https://api.x.com/2/users/by/username/'
                .rawurlencode($username),
            );

        if ($response->status() === 404) {
            return null;
        }

        $response->throw();

        $externalId = $response->json('data.id');

        return is_string($externalId) && $externalId !== ''
            ? $externalId
            : null;
    }
}
