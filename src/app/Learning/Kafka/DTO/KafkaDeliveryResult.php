<?php

namespace App\Learning\Kafka\DTO;

final readonly class KafkaDeliveryResult
{
    public function __construct(
        public string $topic,
        public int $partition,
        public int $offset,
    ) {
    }
}
