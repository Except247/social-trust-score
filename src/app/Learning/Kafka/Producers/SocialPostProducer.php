<?php

namespace App\Learning\Kafka\Producers;

use App\Learning\Kafka\DTO\KafkaDeliveryResult;
use App\Learning\Kafka\DTO\SocialPostEvent;
use RdKafka\Conf;
use RdKafka\Message;
use RdKafka\Producer;
use RuntimeException;

final class SocialPostProducer
{
    private Producer $producer;

    private ?KafkaDeliveryResult $deliveryResult = null;

    private ?string $deliveryError = null;

    private string $topicName;

    private int $flushTimeoutMs;

    public function __construct()
    {
        $this->topicName = config('kafka.topics.social_posts');

        $this->flushTimeoutMs = (int) config(
            'kafka.producer.flush_timeout_ms',
            10000
        );

        $conf = new Conf();

        $conf->set(
            'bootstrap.servers',
            config('kafka.brokers')
        );

        $conf->set(
            'acks',
            config('kafka.producer.acks', 'all')
        );

        $conf->set(
            'enable.idempotence',
            config('kafka.producer.enable_idempotence', true)
                ? 'true'
                : 'false'
        );

        $conf->setDrMsgCb(
            function ($kafka, Message $message): void {
                if ($message->err !== RD_KAFKA_RESP_ERR_NO_ERROR) {
                    $this->deliveryError = $message->errstr();

                    return;
                }

                $this->deliveryResult = new KafkaDeliveryResult(
                    topic: $message->topic_name,
                    partition: $message->partition,
                    offset: $message->offset,
                );
            }
        );

        $this->producer = new Producer($conf);
    }

    public function publish(SocialPostEvent $event): KafkaDeliveryResult
    {
        $this->deliveryResult = null;
        $this->deliveryError = null;

        $payload = json_encode(
            $event->toArray(),
            JSON_THROW_ON_ERROR
        );

        $topic = $this->producer->newTopic($this->topicName);

        $topic->produce(
            RD_KAFKA_PARTITION_UA,
            0,
            $payload,
            $event->getMessageKey()
        );

        $this->producer->poll(0);

        $flushResult = $this->producer->flush(
            $this->flushTimeoutMs
        );

        if ($flushResult !== RD_KAFKA_RESP_ERR_NO_ERROR) {
            throw new RuntimeException(
                'Kafka producer flush failed or timed out.'
            );
        }

        if ($this->deliveryError !== null) {
            throw new RuntimeException(
                'Kafka delivery failed: ' . $this->deliveryError
            );
        }

        if ($this->deliveryResult === null) {
            throw new RuntimeException(
                'Kafka delivery confirmation was not received.'
            );
        }

        return $this->deliveryResult;
    }
}
