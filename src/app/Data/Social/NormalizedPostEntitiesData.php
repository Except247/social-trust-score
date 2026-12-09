<?php

declare(strict_types=1);

namespace App\Data\Social;

final readonly class NormalizedPostEntitiesData
{
    /**
     * @param  list<string>  $links
     * @param  list<string>  $hashtags
     * @param  list<string>  $mentions
     */
    public function __construct(
        public array $links = [],
        public array $hashtags = [],
        public array $mentions = [],
    ) {}

    /** @return array{links: list<string>, hashtags: list<string>, mentions: list<string>} */
    public function toArray(): array
    {
        return [
            'links' => $this->links,
            'hashtags' => $this->hashtags,
            'mentions' => $this->mentions,
        ];
    }
}
