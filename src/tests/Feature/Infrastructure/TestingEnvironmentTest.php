<?php

namespace Tests\Feature\Infrastructure;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;
use Illuminate\Http\Client\StrayRequestException;
use App\Services\Social\Claim\ClaimEmbeddingService;
use Laravel\Ai\Embeddings;
use Laravel\Ai\Prompts\EmbeddingsPrompt;
use RuntimeException;

class TestingEnvironmentTest extends TestCase
{
    public function test_application_uses_testing_environment(): void
    {
        $this->assertSame('testing', app()->environment());
    }

    public function test_application_uses_testing_database(): void
    {
        $identity = DB::selectOne(
            'SELECT current_database() AS database,
                    current_user AS username'
        );

        $this->assertSame('ai_kb_testing', $identity->database);
        $this->assertSame('ai_kb_test_user', $identity->username);
    }

    public function test_application_uses_fake_api_credentials(): void
    {
        $this->assertSame(
            'testing-openai-key',
            config('ai.providers.openai.key')
        );

        $this->assertSame(
            'testing-openai-key',
            config('services.openai.api_key')
        );

        $this->assertSame(
            'testing-twitter-token',
            config('services.x.bearer_token')
        );
    }

    public function test_application_uses_isolated_drivers(): void
    {
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
        $this->assertSame('sync', config('queue.default'));
        $this->assertSame('array', config('mail.default'));
    }

    public function test_fake_http_requests_are_allowed(): void
    {
        Http::fake([
            'https://example.invalid/test' => Http::response([
                'status' => 'ok',
            ], 200),
        ]);

        $response = Http::get('https://example.invalid/test');

        $this->assertSame(200, $response->status());
        $this->assertSame('ok', $response->json('status'));

        Http::assertSentCount(1);
    }

    public function test_unmocked_http_requests_are_blocked(): void
    {
        $this->expectException(StrayRequestException::class);

        Http::get('https://example.invalid/unmocked');
    }

    public function test_fake_embeddings_are_generated(): void
    {
        $text = 'Example normalized claim';

        $vector = array_fill(0, 1536, 0.0);
        $vector[0] = 1.0;

        Embeddings::fake([
            [$vector],
        ])->preventStrayEmbeddings();

        $service = new ClaimEmbeddingService();

        $result = $service->generate($text);

        $this->assertCount(1536, $result);
        $this->assertSame($vector, $result);

        Embeddings::assertGenerated(
            fn (EmbeddingsPrompt $prompt): bool =>
                $prompt->inputs === [$text]
                && $prompt->dimensions === 1536
                && $prompt->model === 'text-embedding-3-small'
                && $prompt->provider->name() === 'openai'
        );
    }

    public function test_unconfigured_embeddings_are_blocked(): void
    {
        $this->expectException(RuntimeException::class);

        $this->expectExceptionMessage(
            'Attempted embedding generation without a fake response.'
        );

        $service = new ClaimEmbeddingService();

        $service->generate('Unexpected claim');
    }
}
