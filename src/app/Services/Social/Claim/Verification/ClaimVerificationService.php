<?php

declare(strict_types=1);

namespace App\Services\Social\Claim\Verification;

use App\Domain\Claims\Enums\ClaimVerdict;
use App\Domain\Claims\Enums\ClaimVerificationStatus;
use App\Models\Claim;
use App\Models\ClaimVerification;
use Illuminate\Support\Facades\DB;

final readonly class ClaimVerificationService
{
    public function getOrStart(Claim $claim): ClaimVerification
    {
        $currentVerification = $claim->currentVerification()->first();

        if ($currentVerification !== null) {
            return $currentVerification;
        }

        return $this->startNew($claim);
    }

    private function startNew(
        Claim $claim,
    ): ClaimVerification {
        return DB::transaction(function () use ($claim) {
            $verification = ClaimVerification::query()->create([
                'claim_id' => $claim->id,
                'status' => ClaimVerificationStatus::Pending,
                'verdict' => null,
                'confidence' => null,
                'checked_at' => null,
            ]);

            $claim->currentVerification()->associate(
                $verification,
            );

            $claim->save();

            return $verification;
        });
    }

    public function markAsProcessing(
        ClaimVerification $verification,
    ): ClaimVerification {
        $verification->update([
            'status' => ClaimVerificationStatus::Processing,
        ]);

        return $verification->refresh();
    }

    public function complete(
        ClaimVerification $verification,
        ClaimVerdict $verdict,
        ?float $confidence = null,
    ): ClaimVerification {
        $verification->update([
            'status' => ClaimVerificationStatus::Completed,
            'verdict' => $verdict,
            'confidence' => $confidence,
            'checked_at' => now(),
        ]);

        return $verification->refresh();
    }

    public function fail(
        ClaimVerification $verification,
    ): ClaimVerification {
        $verification->update([
            'status' => ClaimVerificationStatus::Failed,
            'checked_at' => now(),
        ]);

        return $verification->refresh();
    }
}
