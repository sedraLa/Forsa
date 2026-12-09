<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RateLimitTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        ThrottleRequests::shouldHashKeys(false);
    }

    protected function tearDown(): void
    {
        ThrottleRequests::shouldHashKeys(true);
        parent::tearDown();
    }

    private function ip(): string
    {
        return '127.0.0.1';
    }

    private function limiterKey(string $name, string $by): string
    {
        return $name . ':' . $by;
    }

    public function test_login_rate_limit_returns_429_after_exceeding_limit(): void
    {
        $by  = $this->ip() . '|test@example.com';
        $key = $this->limiterKey('login', $by);
        RateLimiter::clear($key);

        for ($i = 0; $i < 5; $i++) {
            RateLimiter::hit($key, 60);
        }

        $this->postJson('/api/v1/auth/login', [
            'email'    => 'test@example.com',
            'password' => 'wrongpassword',
        ])->assertStatus(429)->assertJsonStructure(['message']);
    }

    public function test_registration_rate_limit_returns_429_after_exceeding_limit(): void
    {
        $key = $this->limiterKey('register', $this->ip());
        RateLimiter::clear($key);

        for ($i = 0; $i < 10; $i++) {
            RateLimiter::hit($key, 60);
        }

        $this->postJson('/api/v1/auth/register', [
            'name'                  => 'Extra User',
            'email'                 => 'extra@example.com',
            'password'              => 'password123',
            'password_confirmation' => 'password123',
        ])->assertStatus(429)->assertJsonStructure(['message']);
    }

    public function test_public_job_search_rate_limit_returns_429_after_exceeding_limit(): void
    {
        $key = $this->limiterKey('public-jobs', $this->ip());
        RateLimiter::clear($key);

        for ($i = 0; $i < 60; $i++) {
            RateLimiter::hit($key, 60);
        }

        $this->getJson('/api/v1/jobs')
            ->assertStatus(429)
            ->assertJsonStructure(['message']);
    }

    public function test_admin_rate_limit_returns_429_without_breaking_role_authorization(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        Sanctum::actingAs($admin);

        $key = $this->limiterKey('admin', (string) $admin->id);
        RateLimiter::clear($key);

        for ($i = 0; $i < 30; $i++) {
            RateLimiter::hit($key, 60);
        }

        $this->postJson('/api/v1/admin/skills', ['name' => 'OverLimit'])
            ->assertStatus(429)
            ->assertJsonStructure(['message']);
    }

    public function test_candidate_still_gets_403_on_admin_routes_not_429(): void
    {
        $candidate = User::factory()->create(['role' => UserRole::Candidate]);
        Sanctum::actingAs($candidate);

        $key = $this->limiterKey('admin', (string) $candidate->id);
        RateLimiter::clear($key);

        $this->postJson('/api/v1/admin/skills', ['name' => 'ShouldBe403'])
            ->assertStatus(403);
    }
}
