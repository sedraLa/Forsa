<?php

namespace Tests\Feature\Auth;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CheckRoleMiddlewareTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware(['auth:sanctum', 'role:admin'])
            ->get('/test-admin-only', fn() => response()->json(['ok' => true]));

        Route::middleware(['auth:sanctum', 'role:company,candidate'])
            ->get('/test-company-or-candidate', fn() => response()->json(['ok' => true]));
    }

    public function test_admin_can_access_admin_only_route(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        Sanctum::actingAs($admin);

        $this->getJson('/test-admin-only')
            ->assertStatus(200)
            ->assertJson(['ok' => true]);
    }

    public function test_candidate_receives_403_on_admin_only_route(): void
    {
        $candidate = User::factory()->create(['role' => UserRole::Candidate]);

        Sanctum::actingAs($candidate);

        $this->getJson('/test-admin-only')
            ->assertStatus(403)
            ->assertJsonStructure(['message']);
    }

    public function test_company_user_can_access_company_or_candidate_route(): void
    {
        $company = User::factory()->create(['role' => UserRole::Company]);

        Sanctum::actingAs($company);

        $this->getJson('/test-company-or-candidate')
            ->assertStatus(200)
            ->assertJson(['ok' => true]);
    }

    public function test_unauthenticated_user_receives_401_before_role_is_checked(): void
    {
        $this->getJson('/test-admin-only')
            ->assertStatus(401);
    }
}
