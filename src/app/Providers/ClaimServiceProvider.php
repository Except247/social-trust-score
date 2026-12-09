<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Claims\Contracts\ClaimEvidenceAnalyzerInterface;
use App\Domain\Claims\Contracts\ClaimExtractorInterface;
use App\Services\Social\Claim\Evidence\Analyzers\AiClaimEvidenceAnalyzer;
use App\Services\Social\Claim\Extraction\Extractors\AiClaimExtractor;
use Illuminate\Support\ServiceProvider;

final class ClaimServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(
            ClaimExtractorInterface::class,
            AiClaimExtractor::class,
        );

        $this->app->bind(
            ClaimEvidenceAnalyzerInterface::class,
            AiClaimEvidenceAnalyzer::class,
        );
    }
}
