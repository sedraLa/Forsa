<?php

namespace Tests\Feature;

use App\Enums\CompanyMembershipRole;
use App\Enums\EmploymentType;
use App\Enums\JobStatus;
use App\Enums\UserRole;
use App\Models\Company;
use App\Models\JobListing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class JobListingTest extends TestCase
{
    use RefreshDatabase;

    private function makeCompany(User $user, string $role = 'owner'): Company
    {
        $company = Company::create(['name' => 'Test Co', 'city' => 'Riyadh']);
        $company->users()->attach($user->id, ['membership_role' => $role]);
        return $company;
    }

    private function jobPayload(array $overrides = []): array
    {
        return array_merge([
            'title'           => 'Backend Developer',
            'description'     => 'Write PHP code.',
            'city'            => 'Riyadh',
            'employment_type' => EmploymentType::FullTime->value,
        ], $overrides);
    }

    public function test_company_owner_can_create_a_draft_job(): void
    {
        $user    = User::factory()->create(['role' => UserRole::Company]);
        $company = $this->makeCompany($user);

        Sanctum::actingAs($user);

        $this->postJson("/api/v1/companies/{$company->id}/jobs", $this->jobPayload())
            ->assertStatus(201)
            ->assertJsonPath('job.status', JobStatus::Draft->value);
    }

    public function test_hr_member_can_create_a_job(): void
    {
        $owner   = User::factory()->create(['role' => UserRole::Company]);
        $hr      = User::factory()->create(['role' => UserRole::Company]);
        $company = $this->makeCompany($owner);
        $company->users()->attach($hr->id, ['membership_role' => CompanyMembershipRole::HR->value]);

        Sanctum::actingAs($hr);

        $this->postJson("/api/v1/companies/{$company->id}/jobs", $this->jobPayload())
            ->assertStatus(201);
    }

    public function test_candidate_cannot_access_company_job_endpoints(): void
    {
        $owner   = User::factory()->create(['role' => UserRole::Company]);
        $company = $this->makeCompany($owner);

        $candidate = User::factory()->create(['role' => UserRole::Candidate]);
        Sanctum::actingAs($candidate);

        $this->postJson("/api/v1/companies/{$company->id}/jobs", $this->jobPayload())
            ->assertStatus(403);
    }

    public function test_company_cannot_create_job_for_another_company(): void
    {
        $owner1   = User::factory()->create(['role' => UserRole::Company]);
        $owner2   = User::factory()->create(['role' => UserRole::Company]);
        $company2 = $this->makeCompany($owner2);

        Sanctum::actingAs($owner1);

        $this->postJson("/api/v1/companies/{$company2->id}/jobs", $this->jobPayload())
            ->assertStatus(403);
    }

    public function test_company_can_list_its_own_jobs(): void
    {
        $user    = User::factory()->create(['role' => UserRole::Company]);
        $company = $this->makeCompany($user);

        Sanctum::actingAs($user);
        $this->postJson("/api/v1/companies/{$company->id}/jobs", $this->jobPayload());
        $this->postJson("/api/v1/companies/{$company->id}/jobs", $this->jobPayload(['title' => 'Frontend Dev']));

        $this->getJson("/api/v1/companies/{$company->id}/jobs")
            ->assertStatus(200)
            ->assertJsonCount(2, 'data');
    }

    public function test_company_cannot_view_another_companys_job(): void
    {
        $owner1   = User::factory()->create(['role' => UserRole::Company]);
        $owner2   = User::factory()->create(['role' => UserRole::Company]);
        $company2 = $this->makeCompany($owner2);

        Sanctum::actingAs($owner2);
        $response = $this->postJson("/api/v1/companies/{$company2->id}/jobs", $this->jobPayload());
        $jobId    = $response->json('job.id');

        Sanctum::actingAs($owner1);
        $this->getJson("/api/v1/companies/{$company2->id}/jobs/{$jobId}")
            ->assertStatus(403);
    }

    public function test_company_can_update_its_own_job(): void
    {
        $user    = User::factory()->create(['role' => UserRole::Company]);
        $company = $this->makeCompany($user);

        Sanctum::actingAs($user);
        $response = $this->postJson("/api/v1/companies/{$company->id}/jobs", $this->jobPayload());
        $jobId    = $response->json('job.id');

        $this->putJson("/api/v1/companies/{$company->id}/jobs/{$jobId}", ['title' => 'Updated Title'])
            ->assertStatus(200)
            ->assertJsonPath('job.title', 'Updated Title');
    }

    public function test_protected_fields_cannot_be_mass_assigned(): void
    {
        $user    = User::factory()->create(['role' => UserRole::Company]);
        $company = $this->makeCompany($user);

        Sanctum::actingAs($user);

        $response = $this->postJson("/api/v1/companies/{$company->id}/jobs", array_merge(
            $this->jobPayload(),
            [
                'status'       => 'published',
                'slug'         => 'my-custom-slug',
                'published_at' => now()->toDateTimeString(),
                'company_id'   => 999,
                'created_by'   => 999,
            ]
        ))->assertStatus(201);

        $this->assertEquals(JobStatus::Draft->value, $response->json('job.status'));
        $this->assertEquals($company->id, $response->json('job.company_id'));
        $this->assertEquals($user->id, $response->json('job.created_by'));
        $this->assertNull($response->json('job.published_at'));
        $this->assertNotEquals('my-custom-slug', $response->json('job.slug'));
    }

    public function test_new_job_receives_a_generated_unique_slug(): void
    {
        $user    = User::factory()->create(['role' => UserRole::Company]);
        $company = $this->makeCompany($user);

        Sanctum::actingAs($user);

        $r1 = $this->postJson("/api/v1/companies/{$company->id}/jobs", $this->jobPayload(['title' => 'PHP Developer']));
        $r2 = $this->postJson("/api/v1/companies/{$company->id}/jobs", $this->jobPayload(['title' => 'PHP Developer']));

        $this->assertEquals('php-developer', $r1->json('job.slug'));
        $this->assertEquals('php-developer-1', $r2->json('job.slug'));
    }

    public function test_company_can_publish_a_valid_draft_job(): void
    {
        $user    = User::factory()->create(['role' => UserRole::Company]);
        $company = $this->makeCompany($user);

        Sanctum::actingAs($user);
        $response = $this->postJson("/api/v1/companies/{$company->id}/jobs", $this->jobPayload());
        $jobId    = $response->json('job.id');

        $this->patchJson("/api/v1/companies/{$company->id}/jobs/{$jobId}/publish")
            ->assertStatus(200)
            ->assertJsonPath('job.status', JobStatus::Published->value);

        $this->assertDatabaseHas('job_listings', [
            'id'     => $jobId,
            'status' => JobStatus::Published->value,
        ]);
    }

    public function test_company_cannot_publish_job_with_expired_deadline(): void
    {
        $user    = User::factory()->create(['role' => UserRole::Company]);
        $company = $this->makeCompany($user);

        Sanctum::actingAs($user);
        $response = $this->postJson("/api/v1/companies/{$company->id}/jobs", $this->jobPayload([
            'application_deadline' => now()->subDay()->toDateTimeString(),
        ]));
        $jobId = $response->json('job.id');

        $this->patchJson("/api/v1/companies/{$company->id}/jobs/{$jobId}/publish")
            ->assertStatus(422);
    }

    public function test_company_can_close_a_published_job(): void
    {
        $user    = User::factory()->create(['role' => UserRole::Company]);
        $company = $this->makeCompany($user);

        Sanctum::actingAs($user);
        $response = $this->postJson("/api/v1/companies/{$company->id}/jobs", $this->jobPayload());
        $jobId    = $response->json('job.id');

        $this->patchJson("/api/v1/companies/{$company->id}/jobs/{$jobId}/publish");

        $this->patchJson("/api/v1/companies/{$company->id}/jobs/{$jobId}/close")
            ->assertStatus(200)
            ->assertJsonPath('job.status', JobStatus::Closed->value);
    }

    public function test_company_cannot_modify_job_belonging_to_another_company(): void
    {
        $owner1   = User::factory()->create(['role' => UserRole::Company]);
        $owner2   = User::factory()->create(['role' => UserRole::Company]);
        $company1 = $this->makeCompany($owner1);
        $company2 = $this->makeCompany($owner2);

        Sanctum::actingAs($owner2);
        $response = $this->postJson("/api/v1/companies/{$company2->id}/jobs", $this->jobPayload());
        $jobId    = $response->json('job.id');

        Sanctum::actingAs($owner1);
        $this->putJson("/api/v1/companies/{$company1->id}/jobs/{$jobId}", ['title' => 'Hijacked'])
            ->assertStatus(403);
    }
}
