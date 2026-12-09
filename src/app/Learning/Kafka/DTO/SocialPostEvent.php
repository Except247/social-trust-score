<?php

namespace App\Learning\Kafka\DTO;

final readonly class SocialPostEvent
{
    public function __construct(
        public string $postId,
        public string $platform,
        public string $text,
        public string $timestamp,
    ) {}

    public function getMessageKey(): string
    {
        return "{$this->platform}:{$this->postId}";
    }

    public function toArray(): array
    {
        return [
            'post_id' => $this->postId,
            'platform' => $this->platform,
            'text' => $this->text,
            'timestamp' => $this->timestamp,
        ];
    }
}
