<?php

namespace Tests\Feature;

use App\Enums\ApplicationStatus;
use App\Enums\CompanyMembershipRole;
use App\Enums\EmploymentType;
use App\Enums\JobStatus;
use App\Enums\UserRole;
use App\Models\ActivityLog;
use App\Models\Application;
use App\Models\CandidateProfile;
use App\Models\Company;
use App\Models\JobListing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CandidateWithdrawTest extends TestCase
{
    use RefreshDatabase;

    private function seedApplication(?ApplicationStatus $status = null): array
    {
        $owner   = User::factory()->create(['role' => UserRole::Company]);
        $company = Company::create(['name' => 'Test Co', 'city' => 'Riyadh']);
        $company->users()->attach($owner->id, ['membership_role' => CompanyMembershipRole::Owner->value]);

        $job = new JobListing([
            'title'           => 'PHP Developer',
            'description'     => 'Write PHP code.',
            'city'            => 'Riyadh',
            'employment_type' => EmploymentType::FullTime,
        ]);
        $job->company_id   = $company->id;
        $job->created_by   = $owner->id;
        $job->status       = JobStatus::Published;
        $job->published_at = now();
        $job->save();

        $user    = User::factory()->create(['role' => UserRole::Candidate]);
        $profile = CandidateProfile::create(['user_id' => $user->id]);

        $app = new Application();
        $app->job_listing_id       = $job->id;
        $app->candidate_profile_id = $profile->id;
        $app->status               = $status ?? ApplicationStatus::Submitted;
        $app->save();

        return [$user, $app];
    }

    public function test_candidate_can_withdraw_their_own_submitted_application(): void
    {
        [$user, $app] = $this->seedApplication(ApplicationStatus::Submitted);

        Sanctum::actingAs($user);

        $this->patchJson("/api/v1/candidate/applications/{$app->id}/withdraw")
            ->assertStatus(200)
            ->assertJsonPath('application.status', 'withdrawn');

        $this->assertDatabaseHas('applications', [
            'id'     => $app->id,
            'status' => 'withdrawn',
        ]);
    }

    public function test_candidate_can_withdraw_an_application_in_reviewing_status(): void
    {
        [$user, $app] = $this->seedApplication(ApplicationStatus::Reviewing);

        Sanctum::actingAs($user);

        $this->patchJson("/api/v1/candidate/applications/{$app->id}/withdraw")
            ->assertStatus(200)
            ->assertJsonPath('application.status', 'withdrawn');
    }

    public function test_candidate_can_withdraw_an_application_in_interview_status(): void
    {
        [$user, $app] = $this->seedApplication(ApplicationStatus::Interview);

        Sanctum::actingAs($user);

        $this->patchJson("/api/v1/candidate/applications/{$app->id}/withdraw")
            ->assertStatus(200)
            ->assertJsonPath('application.status', 'withdrawn');
    }

    public function test_candidate_cannot_withdraw_another_candidates_application(): void
    {
        [$owner, $app] = $this->seedApplication(ApplicationStatus::Submitted);
        $other = User::factory()->create(['role' => UserRole::Candidate]);

        Sanctum::actingAs($other);

        $this->patchJson("/api/v1/candidate/applications/{$app->id}/withdraw")
            ->assertStatus(403);

        $this->assertDatabaseHas('applications', [
            'id'     => $app->id,
            'status' => 'submitted',
        ]);
    }

    public function test_candidate_cannot_withdraw_an_accepted_application(): void
    {
        [$user, $app] = $this->seedApplication(ApplicationStatus::Accepted);

        Sanctum::actingAs($user);

        $this->patchJson("/api/v1/candidate/applications/{$app->id}/withdraw")
            ->assertStatus(422);

        $this->assertDatabaseHas('applications', [
            'id'     => $app->id,
            'status' => 'accepted',
        ]);
    }

    public function test_candidate_cannot_withdraw_a_rejected_application(): void
    {
        [$user, $app] = $this->seedApplication(ApplicationStatus::Rejected);

        Sanctum::actingAs($user);

        $this->patchJson("/api/v1/candidate/applications/{$app->id}/withdraw")
            ->assertStatus(422);
    }

    public function test_candidate_cannot_withdraw_an_already_withdrawn_application(): void
    {
        [$user, $app] = $this->seedApplication(ApplicationStatus::Withdrawn);

        Sanctum::actingAs($user);

        $this->patchJson("/api/v1/candidate/applications/{$app->id}/withdraw")
            ->assertStatus(422);

        $this->assertDatabaseCount('activity_logs', 0);
    }

    public function test_company_users_cannot_access_withdraw_endpoint(): void
    {
        [$user, $app] = $this->seedApplication(ApplicationStatus::Submitted);
        $companyUser = User::factory()->create(['role' => UserRole::Company]);

        Sanctum::actingAs($companyUser);

        $this->patchJson("/api/v1/candidate/applications/{$app->id}/withdraw")
            ->assertStatus(403);
    }

    public function test_unauthenticated_users_receive_401(): void
    {
        [$user, $app] = $this->seedApplication(ApplicationStatus::Submitted);

        $this->patchJson("/api/v1/candidate/applications/{$app->id}/withdraw")
            ->assertStatus(401);
    }

    public function test_withdrawal_creates_activity_log_with_correct_values(): void
    {
        [$user, $app] = $this->seedApplication(ApplicationStatus::Reviewing);

        Sanctum::actingAs($user);

        $this->patchJson("/api/v1/candidate/applications/{$app->id}/withdraw")
            ->assertStatus(200);

        $log = ActivityLog::where('subject_id', $app->id)
            ->where('subject_type', Application::class)
            ->first();

        $this->assertNotNull($log);
        $this->assertEquals($user->id, $log->causer_id);
        $this->assertEquals('status_changed', $log->event);
        $this->assertEquals(['status' => 'reviewing'], $log->old_values);
        $this->assertEquals(['status' => 'withdrawn'], $log->new_values);
    }
}
