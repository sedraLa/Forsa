<?php

namespace Tests\Feature;

use App\Enums\ApplicationStatus;
use App\Enums\CompanyMembershipRole;
use App\Enums\EmploymentType;
use App\Enums\JobStatus;
use App\Enums\UserRole;
use App\Models\Application;
use App\Models\CandidateProfile;
use App\Models\Company;
use App\Models\JobListing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CompanyApplicationTest extends TestCase
{
    use RefreshDatabase;

    private function makeCompany(User $user): Company
    {
        $company = Company::create(['name' => 'Test Co', 'city' => 'Riyadh']);
        $company->users()->attach($user->id, ['membership_role' => CompanyMembershipRole::Owner->value]);
        return $company;
    }

    private function makeJob(Company $company, User $creator): JobListing
    {
        $job = new JobListing([
            'title'           => 'PHP Developer',
            'description'     => 'Write PHP code.',
            'city'            => 'Riyadh',
            'employment_type' => EmploymentType::FullTime,
        ]);
        $job->company_id  = $company->id;
        $job->created_by  = $creator->id;
        $job->status      = JobStatus::Published;
        $job->published_at = now();
        $job->save();
        $job->refresh();
        return $job;
    }

    private function seedApplication(int $jobId, ?ApplicationStatus $status = null): array
    {
        $user    = User::factory()->create(['role' => UserRole::Candidate]);
        $profile = CandidateProfile::create(['user_id' => $user->id]);

        $app = new Application();
        $app->job_listing_id       = $jobId;
        $app->candidate_profile_id = $profile->id;
        $app->status               = $status ?? ApplicationStatus::Submitted;
        $app->save();

        return [$app, $user];
    }

    private function companyOwnerWithJobAndApplication(?ApplicationStatus $status = null): array
    {
        $owner   = User::factory()->create(['role' => UserRole::Company]);
        $company = $this->makeCompany($owner);
        $job     = $this->makeJob($company, $owner);
        [$app]   = $this->seedApplication($job->id, $status);

        return [$owner, $company, $job, $app];
    }

    public function test_company_can_list_applications_for_its_own_job(): void
    {
        [$owner, $company, $job] = $this->companyOwnerWithJobAndApplication();
        $this->seedApplication($job->id);

        Sanctum::actingAs($owner);

        $this->getJson("/api/v1/companies/{$company->id}/jobs/{$job->id}/applications")
            ->assertStatus(200)
            ->assertJsonCount(2, 'data')
            ->assertJsonStructure(['data' => [['id', 'status', 'candidate']]]);
    }

    public function test_company_cannot_list_applications_for_another_companys_job(): void
    {
        $owner1 = User::factory()->create(['role' => UserRole::Company]);
        $owner2 = User::factory()->create(['role' => UserRole::Company]);
        $co1    = $this->makeCompany($owner1);
        $co2    = $this->makeCompany($owner2);
        $job2   = $this->makeJob($co2, $owner2);

        Sanctum::actingAs($owner1);

        $this->getJson("/api/v1/companies/{$co1->id}/jobs/{$job2->id}/applications")
            ->assertStatus(404);
    }

    public function test_company_can_view_an_application_belonging_to_its_job(): void
    {
        [$owner, $company, $job, $app] = $this->companyOwnerWithJobAndApplication();

        Sanctum::actingAs($owner);

        $this->getJson("/api/v1/companies/{$company->id}/jobs/{$job->id}/applications/{$app->id}")
            ->assertStatus(200)
            ->assertJsonPath('application.id', $app->id)
            ->assertJsonStructure(['application' => ['id', 'status', 'candidate' => ['name', 'email']]]);
    }

    public function test_company_cannot_view_an_application_belonging_to_another_job(): void
    {
        $owner1 = User::factory()->create(['role' => UserRole::Company]);
        $co1    = $this->makeCompany($owner1);
        $job1   = $this->makeJob($co1, $owner1);

        $owner2 = User::factory()->create(['role' => UserRole::Company]);
        $co2    = $this->makeCompany($owner2);
        $job2   = $this->makeJob($co2, $owner2);

        [$app] = $this->seedApplication($job2->id);

        Sanctum::actingAs($owner1);

        $this->getJson("/api/v1/companies/{$co1->id}/jobs/{$job1->id}/applications/{$app->id}")
            ->assertStatus(404);
    }

    public function test_company_can_update_application_status(): void
    {
        [$owner, $company, $job, $app] = $this->companyOwnerWithJobAndApplication();

        Sanctum::actingAs($owner);

        $this->patchJson("/api/v1/companies/{$company->id}/jobs/{$job->id}/applications/{$app->id}/status", [
            'status' => 'reviewing',
        ])
            ->assertStatus(200)
            ->assertJsonPath('application.status', 'reviewing');

        $this->assertDatabaseHas('applications', [
            'id'     => $app->id,
            'status' => 'reviewing',
        ]);
    }

    public function test_invalid_status_transition_returns_422(): void
    {
        [$owner, $company, $job, $app] = $this->companyOwnerWithJobAndApplication();

        Sanctum::actingAs($owner);

        $this->patchJson("/api/v1/companies/{$company->id}/jobs/{$job->id}/applications/{$app->id}/status", [
            'status' => 'accepted',
        ])->assertStatus(422);

        $this->patchJson("/api/v1/companies/{$company->id}/jobs/{$job->id}/applications/{$app->id}/status", [
            'status' => 'interview',
        ])->assertStatus(422);
    }

    public function test_terminal_statuses_cannot_be_changed(): void
    {
        [$owner, $company, $job, $app] = $this->companyOwnerWithJobAndApplication(ApplicationStatus::Rejected);

        Sanctum::actingAs($owner);

        $this->patchJson("/api/v1/companies/{$company->id}/jobs/{$job->id}/applications/{$app->id}/status", [
            'status' => 'reviewing',
        ])->assertStatus(422);
    }

    public function test_company_cannot_set_status_to_submitted_or_withdrawn(): void
    {
        [$owner, $company, $job, $app] = $this->companyOwnerWithJobAndApplication();

        Sanctum::actingAs($owner);

        $this->patchJson("/api/v1/companies/{$company->id}/jobs/{$job->id}/applications/{$app->id}/status", [
            'status' => 'submitted',
        ])->assertStatus(422);

        $this->patchJson("/api/v1/companies/{$company->id}/jobs/{$job->id}/applications/{$app->id}/status", [
            'status' => 'withdrawn',
        ])->assertStatus(422);
    }

    public function test_status_change_creates_activity_log_with_old_and_new_values(): void
    {
        [$owner, $company, $job, $app] = $this->companyOwnerWithJobAndApplication();

        Sanctum::actingAs($owner);

        $this->patchJson("/api/v1/companies/{$company->id}/jobs/{$job->id}/applications/{$app->id}/status", [
            'status' => 'reviewing',
        ])->assertStatus(200);

        $this->assertDatabaseHas('activity_logs', [
            'causer_id'    => $owner->id,
            'subject_type' => Application::class,
            'subject_id'   => $app->id,
            'event'        => 'status_changed',
        ]);

        $log = \App\Models\ActivityLog::where('subject_id', $app->id)->first();
        $this->assertEquals(['status' => 'submitted'], $log->old_values);
        $this->assertEquals(['status' => 'reviewing'], $log->new_values);
    }

    public function test_same_status_does_not_create_duplicate_log(): void
    {
        [$owner, $company, $job, $app] = $this->companyOwnerWithJobAndApplication();

        Sanctum::actingAs($owner);
        $base = "/api/v1/companies/{$company->id}/jobs/{$job->id}/applications/{$app->id}/status";

        $this->patchJson($base, ['status' => 'reviewing'])->assertStatus(200);

        $this->patchJson($base, ['status' => 'reviewing'])->assertStatus(200);

        $this->assertDatabaseCount('activity_logs', 1);
    }

    public function test_candidate_cannot_access_company_application_endpoints(): void
    {
        [$owner, $company, $job, $app] = $this->companyOwnerWithJobAndApplication();
        $candidate = User::factory()->create(['role' => UserRole::Candidate]);

        Sanctum::actingAs($candidate);

        $this->getJson("/api/v1/companies/{$company->id}/jobs/{$job->id}/applications")
            ->assertStatus(403);
    }

    public function test_unauthenticated_user_receives_401(): void
    {
        [$owner, $company, $job] = $this->companyOwnerWithJobAndApplication();

        $this->getJson("/api/v1/companies/{$company->id}/jobs/{$job->id}/applications")
            ->assertStatus(401);
    }

    public function test_full_valid_transition_chain_works(): void
    {
        [$owner, $company, $job, $app] = $this->companyOwnerWithJobAndApplication();

        Sanctum::actingAs($owner);
        $base = "/api/v1/companies/{$company->id}/jobs/{$job->id}/applications/{$app->id}/status";

        $this->patchJson($base, ['status' => 'reviewing'])->assertStatus(200);
        $this->patchJson($base, ['status' => 'interview'])->assertStatus(200);
        $this->patchJson($base, ['status' => 'accepted'])->assertStatus(200)
            ->assertJsonPath('application.status', 'accepted');

        $this->assertDatabaseCount('activity_logs', 3);
    }
}
