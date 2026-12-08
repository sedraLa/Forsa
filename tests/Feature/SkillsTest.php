<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Skill;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SkillsTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_user_can_list_skills(): void
    {
        $user = User::factory()->create(['role' => UserRole::Candidate]);
        Skill::create(['name' => 'PHP']);
        Skill::create(['name' => 'Laravel']);

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/skills')
            ->assertStatus(200)
            ->assertJsonCount(2, 'data');
    }

    public function test_unauthenticated_user_cannot_list_skills(): void
    {
        $this->getJson('/api/v1/skills')
            ->assertStatus(401);
    }

    public function test_admin_can_create_a_skill(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        Sanctum::actingAs($admin);

        $this->postJson('/api/v1/admin/skills', ['name' => 'React'])
            ->assertStatus(201)
            ->assertJsonPath('skill.name', 'React');

        $this->assertDatabaseHas('skills', ['name' => 'React']);
    }

    public function test_non_admin_cannot_create_a_skill(): void
    {
        $candidate = User::factory()->create(['role' => UserRole::Candidate]);

        Sanctum::actingAs($candidate);

        $this->postJson('/api/v1/admin/skills', ['name' => 'Vue'])
            ->assertStatus(403);
    }

    public function test_admin_can_update_a_skill(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $skill = Skill::create(['name' => 'Old Name']);

        Sanctum::actingAs($admin);

        $this->putJson("/api/v1/admin/skills/{$skill->id}", ['name' => 'New Name'])
            ->assertStatus(200)
            ->assertJsonPath('skill.name', 'New Name');
    }

    public function test_admin_cannot_create_a_duplicate_skill(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        Skill::create(['name' => 'PHP']);

        Sanctum::actingAs($admin);

        $this->postJson('/api/v1/admin/skills', ['name' => 'PHP'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name']);
    }
}
