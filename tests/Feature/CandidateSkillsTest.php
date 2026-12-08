<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Skill;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CandidateSkillsTest extends TestCase
{
    use RefreshDatabase;

    private function candidate(): User
    {
        return User::factory()->create(['role' => UserRole::Candidate]);
    }

    public function test_candidate_can_list_their_skills(): void
    {
        $user  = $this->candidate();
        $skill = Skill::create(['name' => 'PHP']);

        Sanctum::actingAs($user);

        $profile = $user->candidateProfile()->firstOrCreate(['user_id' => $user->id]);
        $profile->skills()->attach($skill->id);

        $this->getJson('/api/v1/candidate/skills')
            ->assertStatus(200)
            ->assertJsonCount(1, 'skills');
    }

    public function test_candidate_can_attach_a_skill(): void
    {
        $user  = $this->candidate();
        $skill = Skill::create(['name' => 'Laravel']);

        Sanctum::actingAs($user);

        $this->postJson('/api/v1/candidate/skills', ['skill_id' => $skill->id])
            ->assertStatus(201)
            ->assertJsonCount(1, 'skills');
    }

    public function test_candidate_cannot_attach_the_same_skill_twice(): void
    {
        $user  = $this->candidate();
        $skill = Skill::create(['name' => 'Vue']);

        Sanctum::actingAs($user);

        $this->postJson('/api/v1/candidate/skills', ['skill_id' => $skill->id])
            ->assertStatus(201);

        $this->postJson('/api/v1/candidate/skills', ['skill_id' => $skill->id])
            ->assertStatus(409);
    }

    public function test_candidate_can_remove_an_attached_skill(): void
    {
        $user  = $this->candidate();
        $skill = Skill::create(['name' => 'React']);

        Sanctum::actingAs($user);

        $profile = $user->candidateProfile()->firstOrCreate(['user_id' => $user->id]);
        $profile->skills()->attach($skill->id);

        $this->deleteJson("/api/v1/candidate/skills/{$skill->id}")
            ->assertStatus(200)
            ->assertJsonPath('message', 'تم إزالة المهارة بنجاح.');
    }

    public function test_candidate_cannot_remove_a_skill_not_attached_to_their_profile(): void
    {
        $user  = $this->candidate();
        $skill = Skill::create(['name' => 'Angular']);

        Sanctum::actingAs($user);

        $this->deleteJson("/api/v1/candidate/skills/{$skill->id}")
            ->assertStatus(404);
    }
}
