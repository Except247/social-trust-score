<?php

namespace App\Models;

use App\Domain\Social\Enums\PostAvailabilityStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SocialPost extends Model
{
    protected $fillable = [
        'platform_id', 'external_id', 'account_id', 'current_version_id', 'canonical_url',
        'language', 'published_at', 'reply_to_post_id', 'quoted_post_id', 'reposted_post_id',
        'availability_status', 'first_seen_at', 'last_seen_at', 'deleted_at_platform',
    ];

    protected function casts(): array
    {
        return [
            'availability_status' => PostAvailabilityStatus::class,
            'published_at' => 'datetime', 'first_seen_at' => 'datetime',
            'last_seen_at' => 'datetime', 'deleted_at_platform' => 'datetime',
        ];
    }

    public function platform(): BelongsTo
    {
        return $this->belongsTo(SocialPlatform::class, 'platform_id');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(SocialAccount::class, 'account_id');
    }

    public function currentVersion(): BelongsTo
    {
        return $this->belongsTo(SocialPostVersion::class, 'current_version_id');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(SocialPostVersion::class);
    }

    public function replyTarget(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reply_to_post_id');
    }

    public function quotedPost(): BelongsTo
    {
        return $this->belongsTo(self::class, 'quoted_post_id');
    }

    public function repostedPost(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reposted_post_id');
    }
}
