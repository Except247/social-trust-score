<?php

namespace Database\Seeders;

use App\Domain\Social\Enums\PlatformCode;
use App\Models\SocialPlatform;
use Illuminate\Database\Seeder;

class SocialPlatformSeeder extends Seeder
{
    public function run(): void
    {
        SocialPlatform::query()->updateOrCreate(
            ['code' => PlatformCode::Twitter->value],
            ['name' => 'Twitter / X', 'base_url' => 'https://x.com', 'is_active' => true],
        );
    }
}
