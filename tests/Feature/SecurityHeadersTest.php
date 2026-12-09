<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    private function assertSecurityHeaders(\Illuminate\Testing\TestResponse $response): void
    {
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'DENY');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');
    }

    public function test_security_headers_present_on_successful_response(): void
    {
        $user = User::factory()->create(['role' => UserRole::Candidate]);
        Sanctum::actingAs($user);

        $response = $this->getJson('/api/v1/candidate/profile');

        $response->assertStatus(200);
        $this->assertSecurityHeaders($response);
    }

    public function test_security_headers_present_on_401_unauthenticated_response(): void
    {
        $response = $this->getJson('/api/v1/candidate/profile');

        $response->assertStatus(401);
        $this->assertSecurityHeaders($response);
    }

    public function test_security_headers_present_on_403_forbidden_response(): void
    {
        $candidate = User::factory()->create(['role' => UserRole::Candidate]);
        Sanctum::actingAs($candidate);

        $response = $this->postJson('/api/v1/admin/skills', ['name' => 'PHP']);

        $response->assertStatus(403);
        $this->assertSecurityHeaders($response);
    }

    public function test_security_headers_present_on_422_validation_error_response(): void
    {
        $response = $this->postJson('/api/v1/auth/login', []);

        $response->assertStatus(422);
        $this->assertSecurityHeaders($response);
    }

    public function test_security_headers_present_on_404_response(): void
    {
        $response = $this->getJson('/api/v1/jobs/this-slug-does-not-exist');

        $response->assertStatus(404);
        $this->assertSecurityHeaders($response);
    }

    public function test_x_content_type_options_is_nosniff(): void
    {
        $response = $this->getJson('/api/v1/jobs');

        $response->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_x_frame_options_is_deny(): void
    {
        $response = $this->getJson('/api/v1/jobs');

        $response->assertHeader('X-Frame-Options', 'DENY');
    }

    public function test_existing_api_behavior_is_unchanged(): void
    {
        $response = $this->getJson('/api/v1/jobs');

        $response->assertStatus(200)
            ->assertJsonStructure(['data', 'meta']);
    }
}
