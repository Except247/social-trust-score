<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Application\Social\AnalyzeSocialPostService;
use App\Application\Social\IngestSocialPostService;
use App\Domain\Social\Exceptions\InvalidSocialPostPayload;
use App\Domain\Social\Exceptions\TwitterApi\TwitterApiException;
use App\Domain\Social\Exceptions\TwitterHtml\TwitterHtmlException;
use App\Domain\Social\Exceptions\UnsupportedSocialSourceUrl;
use App\Http\Controllers\Controller;
use App\Http\Mappers\SocialPostResponseMapper;
use App\Http\Requests\AnalyzeSourceRequest;
use Illuminate\Http\JsonResponse;

final class SourceAnalysisController extends Controller
{
    public function __construct(
        private readonly IngestSocialPostService $ingestSocialPostService,
        private readonly AnalyzeSocialPostService $analyzeSocialPostService,
        private readonly SocialPostResponseMapper $socialPostResponseMapper,
    ) {}

    public function analyze(AnalyzeSourceRequest $request): JsonResponse
    {
        $payload = $request->validated();

        try {
            $registeredPost = $this->ingestSocialPostService->execute($payload);
            $analysisData = $this->analyzeSocialPostService->execute($registeredPost);
        } catch (TwitterApiException|TwitterHtmlException $exception) {
            return response()->json(['message' => $exception->getMessage()], $exception->httpStatus());
        } catch (UnsupportedSocialSourceUrl|InvalidSocialPostPayload $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'errors' => ['url' => [$exception->getMessage()]],
            ], 422);
        }

        return response()->json([
            'status' => 'completed',
            'source' => $this->socialPostResponseMapper->map($analysisData),
        ]);
    }
}
