<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure;

use Database\Seeders\SocialPlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Fixtures\SocialPostFixture;
use Tests\TestCase;

final class SocialPostFixtureTest extends TestCase
{
    use RefreshDatabase;

    public function test_social_post_fixture_creates_registered_post(): void
    {
        $this->seed(SocialPlatformSeeder::class);

        $text = 'NVIDIA RTX 6090 will have 48 GB of memory.';

        $registeredPost = SocialPostFixture::register(
            postId: '100001',
            authorId: '200001',
            text: $text,
        );

        $this->assertTrue(
            $registeredPost->matchesVersionText,
        );

        $this->assertSame(
            $text,
            $registeredPost->post->textContent,
        );

        $this->assertDatabaseHas('social_accounts', [
            'external_id' => '200001',
        ]);

        $this->assertDatabaseHas('social_posts', [
            'external_id' => '100001',
            'current_version_id' => $registeredPost->versionId,
        ]);

        $this->assertDatabaseHas('social_post_versions', [
            'id' => $registeredPost->versionId,
            'text' => $text,
            'version_number' => 1,
        ]);

        $this->assertDatabaseEmpty('claims');

        $this->assertDatabaseEmpty('claim_occurrences');
    }
}
