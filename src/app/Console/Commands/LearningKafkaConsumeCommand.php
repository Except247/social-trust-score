<?php

namespace App\Console\Commands;

use App\Learning\Kafka\Consumers\SocialPostConsumer;
use Illuminate\Console\Command;
use Throwable;

final class LearningKafkaConsumeCommand extends Command
{
    protected $signature = 'learning:kafka:consume';

    protected $description = 'Consume social posts from Kafka';

    public function handle(SocialPostConsumer $consumer): int
    {
        $this->info('Kafka Consumer started.');
        $this->info('Manual Commit enabled.');
        $this->info('Waiting for messages...');

        try {
            while (true) {
                $message = $consumer->consume();

                if ($message === null) {
                    continue;
                }

                $this->newLine();
                $this->info('New Kafka message received!');

                $this->line('Partition: ' . $message->partition);
                $this->line('Offset: ' . $message->offset);
                $this->line('Key: ' . ($message->key ?? 'null'));

                // Этап 1: обработка сообщения
                $payload = json_decode(
                    $message->payload,
                    true,
                    512,
                    JSON_THROW_ON_ERROR
                );

                if (!is_array($payload)) {
                    throw new \UnexpectedValueException(
                        'Kafka payload must be a JSON object or array.'
                    );
                }

                $this->line(
                    'Payload: ' . json_encode(
                        $payload,
                        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
                    )
                );

                // Здесь позднее будет сохранение в PostgreSQL
                // или запуск обработки публикации.

                $this->info('Message processed successfully.');

                // Этап 2: подтверждение обработки
                $consumer->commit($message);

                $this->info(
                    'Offset committed: ' . ($message->offset + 1)
                );
            }
        } catch (Throwable $exception) {
            $this->error(
                'Kafka processing failed: ' . $exception->getMessage()
            );

            return self::FAILURE;
        } finally {
            $consumer->close();
        }
    }
}
