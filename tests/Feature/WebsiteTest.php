<?php

namespace Tests\Feature;

use App\Models\AiGenerationLog;
use App\Models\GeneratedWebsite;
use App\Models\User;
use App\Services\AiWebsiteGeneratorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class WebsiteTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user  = User::factory()->create();
        $this->token = $this->user->createToken('test')->plainTextToken;
    }

    private function auth(): array
    {
        return ['Authorization' => "Bearer {$this->token}"];
    }

    // ─── Generate ────────────────────────────────────────────────────────────

    public function test_can_generate_website(): void
    {
        $response = $this->withHeaders($this->auth())
            ->postJson('/api/websites/generate', [
                'business_name' => 'TestCorp',
                'business_type' => 'SaaS',
                'description'   => 'We build amazing SaaS tools for small businesses worldwide.',
            ]);

        $response->assertStatus(201)
            ->assertJson(['success' => true])
            ->assertJsonStructure([
                'data' => [
                    'website' => [
                        'id', 'business_name', 'website_title', 'tagline',
                        'about_section', 'services_list',
                    ],
                    'rate_limit',
                ],
            ]);

        $this->assertDatabaseHas('generated_websites', ['business_name' => 'TestCorp']);
        $this->assertDatabaseHas('ai_generation_logs', ['user_id' => $this->user->id]);
    }

    public function test_generate_fails_validation(): void
    {
        $response = $this->withHeaders($this->auth())
            ->postJson('/api/websites/generate', [
                'business_name' => 'A', // too short
                'business_type' => '',  // missing
                'description'   => 'Too short', // < 20 chars
            ]);

        $response->assertStatus(422)
            ->assertJson(['success' => false]);
    }

    public function test_generate_enforces_daily_rate_limit(): void
    {
        $limit = (int) env('AI_DAILY_LIMIT', 5);

        // Exhaust the limit
        AiGenerationLog::factory()->count($limit)->create([
            'user_id'         => $this->user->id,
            'status'          => 'success',
            'generation_date' => today()->toDateString(),
        ]);

        $response = $this->withHeaders($this->auth())
            ->postJson('/api/websites/generate', [
                'business_name' => 'TestCorp',
                'business_type' => 'SaaS',
                'description'   => 'We build amazing SaaS tools for small businesses worldwide.',
            ]);

        $response->assertStatus(429)
            ->assertJson(['success' => false]);
    }

    // ─── Index (Pagination) ───────────────────────────────────────────────────

    public function test_can_list_websites_with_pagination(): void
    {
        GeneratedWebsite::factory()->count(15)->create(['user_id' => $this->user->id]);

        $response = $this->withHeaders($this->auth())
            ->getJson('/api/websites?per_page=5&page=1');

        $response->assertStatus(200)
            ->assertJson(['success' => true])
            ->assertJsonStructure([
                'meta' => [
                    'pagination' => [
                        'current_page', 'per_page', 'total', 'last_page',
                    ],
                ],
            ]);

        $this->assertCount(5, $response->json('data'));
        $this->assertEquals(15, $response->json('meta.pagination.total'));
    }

    public function test_can_search_websites(): void
    {
        GeneratedWebsite::factory()->create([
            'user_id'       => $this->user->id,
            'business_name' => 'UniqueCorpXYZ',
        ]);
        GeneratedWebsite::factory()->count(3)->create(['user_id' => $this->user->id]);

        $response = $this->withHeaders($this->auth())
            ->getJson('/api/websites?search=UniqueCorpXYZ');

        $response->assertStatus(200);
        $this->assertCount(1, $response->json('data'));
    }

    public function test_cannot_see_other_users_websites(): void
    {
        $otherUser    = User::factory()->create();
        $otherWebsite = GeneratedWebsite::factory()->create(['user_id' => $otherUser->id]);

        $response = $this->withHeaders($this->auth())
            ->getJson("/api/websites/{$otherWebsite->id}");

        $response->assertStatus(404);
    }

    // ─── Show ─────────────────────────────────────────────────────────────────

    public function test_can_show_own_website(): void
    {
        $website = GeneratedWebsite::factory()->create(['user_id' => $this->user->id]);

        $response = $this->withHeaders($this->auth())
            ->getJson("/api/websites/{$website->id}");

        $response->assertStatus(200)
            ->assertJsonPath('data.id', $website->id);
    }

    // ─── Update ───────────────────────────────────────────────────────────────

    public function test_can_update_website(): void
    {
        $website = GeneratedWebsite::factory()->create(['user_id' => $this->user->id]);

        $response = $this->withHeaders($this->auth())
            ->putJson("/api/websites/{$website->id}", [
                'tagline' => 'Updated tagline text here',
                'status'  => 'archived',
            ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.tagline', 'Updated tagline text here')
            ->assertJsonPath('data.status', 'archived');
    }

    // ─── Delete & Restore ─────────────────────────────────────────────────────

    public function test_can_soft_delete_website(): void
    {
        $website = GeneratedWebsite::factory()->create(['user_id' => $this->user->id]);

        $this->withHeaders($this->auth())
            ->deleteJson("/api/websites/{$website->id}")
            ->assertStatus(200);

        $this->assertSoftDeleted('generated_websites', ['id' => $website->id]);
    }

    public function test_can_restore_deleted_website(): void
    {
        $website = GeneratedWebsite::factory()->create(['user_id' => $this->user->id]);
        $website->delete();

        $response = $this->withHeaders($this->auth())
            ->postJson("/api/websites/{$website->id}/restore");

        $response->assertStatus(200);
        $this->assertNotSoftDeleted('generated_websites', ['id' => $website->id]);
    }

    // ─── History ─────────────────────────────────────────────────────────────

    public function test_can_view_generation_history(): void
    {
        AiGenerationLog::factory()->count(3)->create(['user_id' => $this->user->id]);

        $response = $this->withHeaders($this->auth())
            ->getJson('/api/generation-history');

        $response->assertStatus(200)
            ->assertJsonStructure(['meta' => ['pagination']]);

        $this->assertCount(3, $response->json('data'));
    }

    public function test_rate_limit_status_endpoint(): void
    {
        $response = $this->withHeaders($this->auth())
            ->getJson('/api/rate-limit-status');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'data' => ['allowed', 'used', 'limit', 'remaining', 'resets_at'],
            ]);
    }
}
