<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class Claim extends Model
{
    protected $fillable = [
        'normalized_text',
        'subject_id',
        'embedding',
    ];

    protected function casts(): array
    {
        return [
            'embedding' => 'array',
        ];
    }

    public function subjectModel(): BelongsTo
    {
        return $this->belongsTo(
            Subject::class,
            'subject_id',
        );
    }

    public function verifications(): HasMany
    {
        return $this->hasMany(ClaimVerification::class);
    }

    public function currentVerification(): BelongsTo
    {
        return $this->belongsTo(
            ClaimVerification::class,
            'current_verification_id',
        );
    }

    public function occurrences(): HasMany
    {
        return $this->hasMany(ClaimOccurrence::class);
    }
}
