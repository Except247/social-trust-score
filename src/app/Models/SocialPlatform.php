<?php

namespace App\Models;

use App\Domain\Social\Enums\PlatformCode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SocialPlatform extends Model
{
    protected $fillable = ['code', 'name', 'base_url', 'is_active', 'capabilities'];

    protected function casts(): array
    {
        return ['code' => PlatformCode::class, 'is_active' => 'boolean', 'capabilities' => 'array'];
    }

    public function accounts(): HasMany
    {
        return $this->hasMany(SocialAccount::class, 'platform_id');
    }

    public function posts(): HasMany
    {
        return $this->hasMany(SocialPost::class, 'platform_id');
    }
}
