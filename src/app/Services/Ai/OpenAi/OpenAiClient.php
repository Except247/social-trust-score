<?php

namespace App\Services\Ai\OpenAi;

use App\Data\Ai\LanguageModelRequest;
use App\Data\Ai\LanguageModelResponse;
use App\Services\Ai\Contracts\LanguageModelClientInterface;
use Illuminate\Http\Client\Factory as HttpFactory;
use RuntimeException;

final class OpenAiClient implements LanguageModelClientInterface
{
    public function __construct(
        private readonly HttpFactory $http,
    ) {}

    public function generate(
        LanguageModelRequest $request
    ): LanguageModelResponse {
        $model = $request->model
            ?? config('services.openai.model');

        $payload = [
            'model' => $model,
            'input' => $this->buildInput($request),
        ];

        if ($request->maxOutputTokens !== null) {
            $payload['max_output_tokens'] = $request->maxOutputTokens;
        }

        $response = $this->http
            ->withToken(config('services.openai.api_key'))
            ->acceptJson()
            ->post(
                'https://api.openai.com/v1/responses',
                $payload,
            )
            ->throw()
            ->json();

        return new LanguageModelResponse(
            content: $this->extractOutputText($response),
            model: $response['model'] ?? $model,
            inputTokens: $response['usage']['input_tokens'] ?? null,
            outputTokens: $response['usage']['output_tokens'] ?? null,
        );
    }

    private function buildInput(
        LanguageModelRequest $request
    ): array {
        $input = [];

        if ($request->systemPrompt !== null) {
            $input[] = [
                'role' => 'system',
                'content' => $request->systemPrompt,
            ];
        }

        $input[] = [
            'role' => 'user',
            'content' => $request->prompt,
        ];

        return $input;
    }

    private function extractOutputText(array $response): string
    {
        foreach ($response['output'] ?? [] as $output) {
            if (($output['type'] ?? null) !== 'message') {
                continue;
            }

            foreach ($output['content'] ?? [] as $content) {
                if (($content['type'] ?? null) === 'output_text') {
                    return $content['text'] ?? '';
                }
            }
        }

        throw new RuntimeException(
            'OpenAI response does not contain output text.'
        );
    }
}
