<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class ClaimOccurrence extends Model
{
    protected $fillable = [
        'claim_id',
        'social_post_version_id',
        'original_text',
    ];

    public function claim(): BelongsTo
    {
        return $this->belongsTo(Claim::class);
    }

    public function postVersion(): BelongsTo
    {
        return $this->belongsTo(
            SocialPostVersion::class,
            'social_post_version_id',
        );
    }
}
