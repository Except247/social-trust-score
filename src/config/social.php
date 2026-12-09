<?php

declare(strict_types=1);

return [
    'twitter_html' => [
        'timeout' => (int) env('TWITTER_HTML_TIMEOUT', 15),
        'connect_timeout' => (int) env('TWITTER_HTML_CONNECT_TIMEOUT', 5),
        'max_response_bytes' => (int) env('TWITTER_HTML_MAX_RESPONSE_BYTES', 2097152),
        'user_agent' => env('TWITTER_HTML_USER_AGENT', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36'),
    ],
];
