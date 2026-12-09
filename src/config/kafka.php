<?php

return [
    'brokers' => env('KAFKA_BROKERS', 'kafka:29092'),

    'topics' => [
        'social_posts' => env(
            'KAFKA_TOPIC_SOCIAL_POSTS',
            'learning.social-posts'
        ),
    ],

    'producer' => [
        'acks' => 'all',
        'enable_idempotence' => true,
        'flush_timeout_ms' => 10000,
    ],

    'consumer' => [
        'group_id' => env(
            'KAFKA_CONSUMER_GROUP',
            'learning-social-posts'
        ),

        'auto_offset_reset' => 'earliest',

        'enable_auto_commit' => false,

        'consume_timeout_ms' => 1000,
    ],
];
