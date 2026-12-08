<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CandidateProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_candidate_can_retrieve_their_profile(): void
    {
        $user = User::factory()->create(['role' => UserRole::Candidate]);

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/candidate/profile')
            ->assertStatus(200)
            ->assertJsonStructure(['profile' => ['id', 'phone', 'city', 'bio']]);
    }

    public function test_candidate_can_update_their_profile(): void
    {
        $user = User::factory()->create(['role' => UserRole::Candidate]);

        Sanctum::actingAs($user);

        $this->putJson('/api/v1/candidate/profile', [
            'phone' => '0501234567',
            'city'  => 'Riyadh',
            'bio'   => 'Laravel developer.',
        ])
            ->assertStatus(200)
            ->assertJsonPath('profile.phone', '0501234567')
            ->assertJsonPath('profile.city', 'Riyadh')
            ->assertJsonPath('profile.bio', 'Laravel developer.');
    }

    public function test_candidate_cannot_change_user_id_via_update(): void
    {
        $user    = User::factory()->create(['role' => UserRole::Candidate]);
        $other   = User::factory()->create(['role' => UserRole::Candidate]);

        Sanctum::actingAs($user);

        $this->putJson('/api/v1/candidate/profile', [
            'user_id' => $other->id,
            'city'    => 'Jeddah',
        ])->assertStatus(200);

        $this->assertDatabaseHas('candidate_profiles', [
            'user_id' => $user->id,
            'city'    => 'Jeddah',
        ]);
    }

    public function test_company_user_cannot_access_candidate_profile_endpoint(): void
    {
        $user = User::factory()->create(['role' => UserRole::Company]);

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/candidate/profile')
            ->assertStatus(403);
    }
}
