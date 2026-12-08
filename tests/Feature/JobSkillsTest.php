<?php

namespace Tests\Feature;

use App\Enums\EmploymentType;
use App\Enums\JobStatus;
use App\Enums\UserRole;
use App\Models\Company;
use App\Models\JobListing;
use App\Models\Skill;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class JobSkillsTest extends TestCase
{
    use RefreshDatabase;

    private function makeCompany(User $user, string $role = 'owner'): Company
    {
        $company = Company::create(['name' => 'Test Co', 'city' => 'Riyadh']);
        $company->users()->attach($user->id, ['membership_role' => $role]);
        return $company;
    }

    private function makeJob(Company $company, User $creator): JobListing
    {
        $job = new JobListing([
            'title'           => 'Developer',
            'description'     => 'Write code.',
            'city'            => 'Riyadh',
            'employment_type' => EmploymentType::FullTime,
            'status'          => JobStatus::Draft,
        ]);
        $job->company_id = $company->id;
        $job->created_by = $creator->id;
        $job->save();
        $job->refresh();
        return $job;
    }

    public function test_company_owner_can_assign_skills_to_job(): void
    {
        $user    = User::factory()->create(['role' => UserRole::Company]);
        $company = $this->makeCompany($user);
        $job     = $this->makeJob($company, $user);
        $skill   = Skill::create(['name' => 'PHP']);

        Sanctum::actingAs($user);

        $this->putJson("/api/v1/companies/{$company->id}/jobs/{$job->id}/skills", [
            'skills' => [$skill->id],
        ])
            ->assertStatus(200)
            ->assertJsonCount(1, 'job.skills');
    }

    public function test_hr_member_can_update_job_skills(): void
    {
        $owner   = User::factory()->create(['role' => UserRole::Company]);
        $hr      = User::factory()->create(['role' => UserRole::Company]);
        $company = $this->makeCompany($owner);
        $company->users()->attach($hr->id, ['membership_role' => 'hr']);
        $job   = $this->makeJob($company, $owner);
        $skill = Skill::create(['name' => 'Laravel']);

        Sanctum::actingAs($hr);

        $this->putJson("/api/v1/companies/{$company->id}/jobs/{$job->id}/skills", [
            'skills' => [$skill->id],
        ])->assertStatus(200);
    }

    public function test_company_can_replace_existing_job_skills(): void
    {
        $user    = User::factory()->create(['role' => UserRole::Company]);
        $company = $this->makeCompany($user);
        $job     = $this->makeJob($company, $user);
        $php     = Skill::create(['name' => 'PHP']);
        $vue     = Skill::create(['name' => 'Vue']);

        $job->skills()->attach($php->id);

        Sanctum::actingAs($user);

        $this->putJson("/api/v1/companies/{$company->id}/jobs/{$job->id}/skills", [
            'skills' => [$vue->id],
        ])
            ->assertStatus(200)
            ->assertJsonCount(1, 'job.skills')
            ->assertJsonPath('job.skills.0.name', 'Vue');
    }

    public function test_company_can_remove_all_skills_with_empty_array(): void
    {
        $user    = User::factory()->create(['role' => UserRole::Company]);
        $company = $this->makeCompany($user);
        $job     = $this->makeJob($company, $user);
        $skill   = Skill::create(['name' => 'React']);

        $job->skills()->attach($skill->id);

        Sanctum::actingAs($user);

        $this->putJson("/api/v1/companies/{$company->id}/jobs/{$job->id}/skills", [
            'skills' => [],
        ])
            ->assertStatus(200)
            ->assertJsonCount(0, 'job.skills');

        $this->assertDatabaseCount('job_skill', 0);
    }

    public function test_invalid_skill_ids_return_422(): void
    {
        $user    = User::factory()->create(['role' => UserRole::Company]);
        $company = $this->makeCompany($user);
        $job     = $this->makeJob($company, $user);

        Sanctum::actingAs($user);

        $this->putJson("/api/v1/companies/{$company->id}/jobs/{$job->id}/skills", [
            'skills' => [9999],
        ])->assertStatus(422)->assertJsonValidationErrors(['skills.0']);
    }

    public function test_duplicate_skill_ids_in_request_are_rejected(): void
    {
        $user    = User::factory()->create(['role' => UserRole::Company]);
        $company = $this->makeCompany($user);
        $job     = $this->makeJob($company, $user);
        $skill   = Skill::create(['name' => 'Docker']);

        Sanctum::actingAs($user);

        $this->putJson("/api/v1/companies/{$company->id}/jobs/{$job->id}/skills", [
            'skills' => [$skill->id, $skill->id],
        ])->assertStatus(422)->assertJsonValidationErrors(['skills.1']);
    }

    public function test_candidate_cannot_access_job_skills_endpoint(): void
    {
        $owner   = User::factory()->create(['role' => UserRole::Company]);
        $company = $this->makeCompany($owner);
        $job     = $this->makeJob($company, $owner);

        $candidate = User::factory()->create(['role' => UserRole::Candidate]);
        Sanctum::actingAs($candidate);

        $this->putJson("/api/v1/companies/{$company->id}/jobs/{$job->id}/skills", [
            'skills' => [],
        ])->assertStatus(403);
    }

    public function test_company_cannot_modify_skills_of_another_companys_job(): void
    {
        $owner1   = User::factory()->create(['role' => UserRole::Company]);
        $owner2   = User::factory()->create(['role' => UserRole::Company]);
        $company1 = $this->makeCompany($owner1);
        $company2 = $this->makeCompany($owner2);
        $job      = $this->makeJob($company2, $owner2);

        Sanctum::actingAs($owner1);

        $this->putJson("/api/v1/companies/{$company1->id}/jobs/{$job->id}/skills", [
            'skills' => [],
        ])->assertStatus(403);
    }

    public function test_returned_job_resource_includes_skills(): void
    {
        $user    = User::factory()->create(['role' => UserRole::Company]);
        $company = $this->makeCompany($user);
        $job     = $this->makeJob($company, $user);
        $skill   = Skill::create(['name' => 'MySQL']);

        Sanctum::actingAs($user);

        $response = $this->putJson("/api/v1/companies/{$company->id}/jobs/{$job->id}/skills", [
            'skills' => [$skill->id],
        ])->assertStatus(200);

        $this->assertArrayHasKey('skills', $response->json('job'));
        $this->assertEquals('MySQL', $response->json('job.skills.0.name'));
    }
}
