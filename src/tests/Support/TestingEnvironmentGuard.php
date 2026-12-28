<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\Embeddings;
use RuntimeException;

final class TestingEnvironmentGuard
{
    public static function ensureSafe(Application $app): void
    {
        $config = $app->make('config');

        if (
            ! $app->environment('testing')
            || $config->get('database.default') !== 'pgsql'
            || $config->get('database.connections.pgsql.host') !== 'postgres'
            || $config->get('database.connections.pgsql.database') !== 'ai_kb_testing'
            || $config->get('database.connections.pgsql.username') !== 'ai_kb_test_user'
            || ! empty($config->get('database.connections.pgsql.url'))
        ) {
            throw new RuntimeException(
                'Unsafe testing environment: invalid database configuration.'
            );
        }

        $connection = $app->make('db')->connection();

        $identity = $connection->selectOne(
            'SELECT current_database() AS database,
                    current_user AS username'
        );

        if (
            $identity->database !== 'ai_kb_testing'
            || $identity->username !== 'ai_kb_test_user'
        ) {
            throw new RuntimeException(
                'Unsafe testing environment: unexpected database connection.'
            );
        }

        Http::preventStrayRequests();

        Embeddings::fake()->preventStrayEmbeddings();
    }
}
