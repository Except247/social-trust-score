<?php

declare(strict_types=1);

namespace App\Data\Social\ParsedData\Twitter;

use DateTimeImmutable;

final readonly class TwitterAuthorData
{
    public function __construct(
        public ?string $externalId,
        public string $username,
        public string $handle,
        public string $displayName,

        public string $profileUrl,
        public ?string $websiteUrl,

        public ?string $description,
        public ?string $location,

        public ?string $avatarUrl,
        public ?string $bannerUrl,

        public ?bool $verified,
        public ?bool $official,
        public ?bool $protected,

        public ?DateTimeImmutable $registeredAt,

        public ?int $followersCount,
        public ?int $followingCount,
        public ?int $postsCount,
    ) {}

    public function withExternalId(string $externalId): self
    {
        return new self(
            externalId: $externalId,
            username: $this->username,
            handle: $this->handle,
            displayName: $this->displayName,
            profileUrl: $this->profileUrl,
            websiteUrl: $this->websiteUrl,
            description: $this->description,
            location: $this->location,
            avatarUrl: $this->avatarUrl,
            bannerUrl: $this->bannerUrl,
            verified: $this->verified,
            official: $this->official,
            protected: $this->protected,
            registeredAt: $this->registeredAt,
            followersCount: $this->followersCount,
            followingCount: $this->followingCount,
            postsCount: $this->postsCount,
        );
    }
}
