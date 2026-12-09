<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SocialPostVersion extends Model
{
    protected $fillable = [
        'social_post_id', 'version_number', 'text', 'content_hash',
        'normalized_data', 'observed_at',
    ];

    protected function casts(): array
    {
        return ['normalized_data' => 'array', 'observed_at' => 'datetime'];
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(SocialPost::class, 'social_post_id');
    }

    public function media(): BelongsToMany
    {
        return $this->belongsToMany(MediaAsset::class, 'social_post_version_media')
            ->withPivot(['position', 'metadata'])->withTimestamps()->orderByPivot('position');
    }

    public function claimOccurrences(): HasMany
    {
        return $this->hasMany(ClaimOccurrence::class);
    }
}
