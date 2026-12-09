<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SocialAccount extends Model
{
    protected $fillable = [
        'platform_id', 'external_id', 'handle', 'display_name', 'profile_url',
        'is_official', 'metadata', 'first_seen_at', 'last_seen_at',
    ];

    protected function casts(): array
    {
        return [
            'is_official' => 'boolean', 'metadata' => 'array',
            'first_seen_at' => 'datetime', 'last_seen_at' => 'datetime',
        ];
    }

    public function platform(): BelongsTo
    {
        return $this->belongsTo(SocialPlatform::class, 'platform_id');
    }

    public function posts(): HasMany
    {
        return $this->hasMany(SocialPost::class, 'account_id');
    }
}
