<?php

namespace App\Models;

use App\Domain\Social\Enums\MediaDownloadStatus;
use App\Domain\Social\Enums\MediaType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class MediaAsset extends Model
{
    protected $fillable = [
        'platform_id', 'external_id', 'type', 'source_url', 'storage_disk', 'storage_path',
        'mime_type', 'size_bytes', 'width', 'height', 'duration_ms', 'sha256',
        'download_status', 'download_error', 'download_attempted_at', 'downloaded_at', 'metadata',
    ];

    protected function casts(): array
    {
        return [
            'type' => MediaType::class, 'download_status' => MediaDownloadStatus::class,
            'metadata' => 'array', 'download_attempted_at' => 'datetime', 'downloaded_at' => 'datetime',
        ];
    }

    public function platform(): BelongsTo
    {
        return $this->belongsTo(SocialPlatform::class, 'platform_id');
    }

    public function versions(): BelongsToMany
    {
        return $this->belongsToMany(SocialPostVersion::class, 'social_post_version_media')
            ->withPivot(['position', 'metadata'])->withTimestamps();
    }
}
