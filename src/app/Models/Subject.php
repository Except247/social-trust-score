<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class Subject extends Model
{
    protected $fillable = [
        'name',
        'normalized_name',
        'official_sources',
    ];

    protected function casts(): array
    {
        return [
            'official_sources' => 'array',
        ];
    }

    public function claims(): HasMany
    {
        return $this->hasMany(Claim::class);
    }
}
