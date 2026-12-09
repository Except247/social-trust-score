<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Claims\Enums\ClaimVerdict;
use App\Domain\Claims\Enums\ClaimVerificationStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class ClaimVerification extends Model
{
    protected $fillable = [
        'claim_id',
        'status',
        'verdict',
        'confidence',
        'checked_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => ClaimVerificationStatus::class,
            'verdict' => ClaimVerdict::class,
            'confidence' => 'float',
            'checked_at' => 'datetime',
        ];
    }

    public function claim(): BelongsTo
    {
        return $this->belongsTo(Claim::class);
    }
}
