<?php

namespace Tests\Feature;

use App\Enums\CompanyMembershipRole;
use App\Enums\EmploymentType;
use App\Enums\JobStatus;
use App\Enums\UserRole;
use App\Models\Application;
use App\Models\CandidateProfile;
use App\Models\Company;
use App\Models\JobListing;
use App\Models\User;
use App\Scopes\PublicJobScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ApplicationTest extends TestCase
{
    use RefreshDatabase;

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

    private function seedApplication(int $jobId, int $profileId): Application
    {
        $app = new Application();
        $app->job_listing_id       = $jobId;
        $app->candidate_profile_id = $profileId;
        $app->status               = \App\Enums\ApplicationStatus::Submitted;
        $app->save();
        return $app;
    }

    private function companyWithJob(array $jobOverrides = []): array
    {
        $owner   = User::factory()->create(['role' => UserRole::Company]);
        $company = Company::create(['name' => 'Acme', 'city' => 'Riyadh']);
        $company->users()->attach($owner->id, ['membership_role' => CompanyMembershipRole::Owner->value]);

        $job = new JobListing(array_merge([
            'title'           => 'PHP Developer',
            'description'     => 'Write PHP code.',
            'city'            => 'Riyadh',
            'employment_type' => EmploymentType::FullTime,
        ], $jobOverrides));
        $job->company_id  = $company->id;
        $job->created_by  = $owner->id;
        $job->status      = JobStatus::Published;
        $job->published_at = now();
        $job->save();
        $job->refresh();

        return [$company, $job];
    }

    private function candidateWithProfile(): array
    {
        $user    = User::factory()->create(['role' => UserRole::Candidate]);
        $profile = CandidateProfile::create(['user_id' => $user->id]);
        return [$user, $profile];
    }

    public function test_candidate_can_successfully_apply_to_a_published_job(): void
    {
        [, $job]            = $this->companyWithJob();
        [$user]             = $this->candidateWithProfile();

        Sanctum::actingAs($user);

        $this->postJson("/api/v1/jobs/{$job->slug}/applications", [
            'cover_letter' => 'I am interested.',
        ])
            ->assertStatus(201)
            ->assertJsonStructure(['message', 'application' => ['id', 'status', 'job']]);
    }

    public function test_application_starts_with_submitted_status(): void
    {
        [, $job]  = $this->companyWithJob();
        [$user]   = $this->candidateWithProfile();

        Sanctum::actingAs($user);

        $this->postJson("/api/v1/jobs/{$job->slug}/applications")
            ->assertStatus(201)
            ->assertJsonPath('application.status', 'submitted');
    }

    public function test_duplicate_application_returns_409(): void
    {
        [, $job]            = $this->companyWithJob();
        [$user, $profile]   = $this->candidateWithProfile();

        $this->seedApplication($job->id, $profile->id);

        Sanctum::actingAs($user);

        $this->postJson("/api/v1/jobs/{$job->slug}/applications")
            ->assertStatus(409);
    }

    public function test_candidate_cannot_apply_to_a_draft_job(): void
    {
        [, $job] = $this->companyWithJob();
        $job->withoutGlobalScope(PublicJobScope::class);
        $job->status = JobStatus::Draft;
        $job->save();

        [$user] = $this->candidateWithProfile();
        Sanctum::actingAs($user);

        $this->postJson("/api/v1/jobs/{$job->slug}/applications")
            ->assertStatus(404);
    }

    public function test_candidate_cannot_apply_to_a_closed_job(): void
    {
        [, $job] = $this->companyWithJob();
        $job->withoutGlobalScope(PublicJobScope::class);
        $job->status = JobStatus::Closed;
        $job->save();

        [$user] = $this->candidateWithProfile();
        Sanctum::actingAs($user);

        $this->postJson("/api/v1/jobs/{$job->slug}/applications")
            ->assertStatus(404);
    }

    public function test_candidate_cannot_apply_to_job_with_expired_deadline(): void
    {
        [, $job] = $this->companyWithJob();
        $job->application_deadline = now()->subDay();
        $job->save();

        [$user] = $this->candidateWithProfile();
        Sanctum::actingAs($user);

        $this->postJson("/api/v1/jobs/{$job->slug}/applications")
            ->assertStatus(404);
    }

    public function test_company_user_cannot_submit_a_candidate_application(): void
    {
        [, $job] = $this->companyWithJob();
        $company = User::factory()->create(['role' => UserRole::Company]);

        Sanctum::actingAs($company);

        $this->postJson("/api/v1/jobs/{$job->slug}/applications")
            ->assertStatus(403);
    }

    public function test_unauthenticated_user_cannot_submit_an_application(): void
    {
        [, $job] = $this->companyWithJob();

        $this->postJson("/api/v1/jobs/{$job->slug}/applications")
            ->assertStatus(401);
    }

    public function test_candidate_can_list_only_their_own_applications(): void
    {
        [, $job]              = $this->companyWithJob();
        [$user1, $profile1]   = $this->candidateWithProfile();
        [, $profile2]         = $this->candidateWithProfile();

        $this->seedApplication($job->id, $profile1->id);
        $this->seedApplication($job->id, $profile2->id);

        Sanctum::actingAs($user1);

        $this->getJson('/api/v1/candidate/applications')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data');
    }

    public function test_candidate_cannot_view_another_candidates_application(): void
    {
        [, $job]            = $this->companyWithJob();
        [$user1]            = $this->candidateWithProfile();
        [, $profile2]       = $this->candidateWithProfile();

        $application = $this->seedApplication($job->id, $profile2->id);

        Sanctum::actingAs($user1);

        $this->getJson("/api/v1/candidate/applications/{$application->id}")
            ->assertStatus(403);
    }

    public function test_protected_fields_cannot_be_mass_assigned(): void
    {
        [, $job]  = $this->companyWithJob();
        [$user]   = $this->candidateWithProfile();

        Sanctum::actingAs($user);

        $response = $this->postJson("/api/v1/jobs/{$job->slug}/applications", [
            'cover_letter'        => 'Valid letter.',
            'status'              => 'accepted',
            'candidate_profile_id' => 9999,
            'job_listing_id'      => 9999,
        ])->assertStatus(201);

        $this->assertEquals('submitted', $response->json('application.status'));
    }

    public function test_application_submission_rate_limiter_is_applied(): void
    {
        [, $job]  = $this->companyWithJob();
        [$user]   = $this->candidateWithProfile();

        Sanctum::actingAs($user);

        $key = 'applications:' . $user->id;
        RateLimiter::clear($key);

        for ($i = 0; $i < 10; $i++) {
            RateLimiter::hit($key, 60);
        }

        $this->postJson("/api/v1/jobs/{$job->slug}/applications")
            ->assertStatus(429);
    }
}
