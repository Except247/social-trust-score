<?php

namespace App\Console\Commands;

use App\Learning\Kafka\DTO\SocialPostEvent;
use App\Learning\Kafka\Producers\SocialPostProducer;
use Illuminate\Console\Command;
use Throwable;

final class LearningKafkaProduceCommand extends Command
{
    protected $signature = 'learning:kafka:produce';

    protected $description = 'Publish a test social post to Kafka';

    public function handle(
        SocialPostProducer $producer
    ): int {
        $event = new SocialPostEvent(
            postId: (string) random_int(1000, 9999),
            platform: 'twitter',
            text: 'Test post from Laravel Producer',
            timestamp: now()->toIso8601String(),
        );

        try {
            $result = $producer->publish($event);

            $this->info('Kafka message delivered successfully.');

            $this->line('Topic: ' . $result->topic);
            $this->line('Partition: ' . $result->partition);
            $this->line('Offset: ' . $result->offset);
            $this->line('Message key: ' . $event->getMessageKey());
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
