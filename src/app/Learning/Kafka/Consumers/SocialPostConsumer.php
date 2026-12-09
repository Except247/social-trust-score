<?php

namespace App\Learning\Kafka\Consumers;

use RdKafka\Conf;
use RdKafka\KafkaConsumer;
use RdKafka\Message;
use RuntimeException;

final class SocialPostConsumer
{
    private KafkaConsumer $consumer;

    private int $consumeTimeoutMs;

    public function __construct()
    {
        $conf = new Conf();

        $conf->set(
            'bootstrap.servers',
            config('kafka.brokers')
        );

        $conf->set(
            'group.id',
            config('kafka.consumer.group_id')
        );

        $conf->set(
            'auto.offset.reset',
            config('kafka.consumer.auto_offset_reset')
        );

        $conf->set(
            'enable.auto.commit',
            config('kafka.consumer.enable_auto_commit')
                ? 'true'
                : 'false'
        );

        $this->consumeTimeoutMs = (int) config(
            'kafka.consumer.consume_timeout_ms',
            1000
        );

        $this->consumer = new KafkaConsumer($conf);

        $this->consumer->subscribe([
            config('kafka.topics.social_posts'),
        ]);
    }

    public function consume(): ?Message
    {
        $message = $this->consumer->consume(
            $this->consumeTimeoutMs
        );

        switch ($message->err) {
            case RD_KAFKA_RESP_ERR_NO_ERROR:
                return $message;

            case RD_KAFKA_RESP_ERR__TIMED_OUT:
                return null;

            case RD_KAFKA_RESP_ERR__PARTITION_EOF:
                return null;

            default:
                throw new RuntimeException(
                    'Kafka consumer error: ' . $message->errstr()
                );
        }
    }

    public function close(): void
    {
        $this->consumer->close();
    }

    public function commit(Message $message): void
    {
        $this->consumer->commit($message);
    }
}
