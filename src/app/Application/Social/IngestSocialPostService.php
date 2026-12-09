<?php

declare(strict_types=1);

namespace App\Application\Social;

use App\Data\Social\RegisteredSocialPostData;
use App\Domain\Social\Exceptions\InvalidSocialPostPayload;
use App\Services\Social\Parsers\SocialPostParserService;
use App\Services\Social\SocialPostRegistrationService;
use App\Services\Social\SocialRouterService;

final readonly class IngestSocialPostService
{
    public function __construct(
        private SocialRouterService $router,
        private SocialPostParserService $parser,
        private SocialPostRegistrationService $registrationService
    ) {}

    /** @param array<string, mixed> $payload */
    public function execute(array $payload): RegisteredSocialPostData
    {
        $url = $payload['url'] ?? null;

        if (! is_string($url) || trim($url) === '') {
            throw InvalidSocialPostPayload::missing('url');
        }

        $socialPlatformType = $this->router->detect($url);

        $postData = $this->parser->parse(
            url: $url,
            socialPlatformType: $socialPlatformType,
        );

        return $this->registrationService->register($postData);
    }
}
