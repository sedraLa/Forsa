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
use App\Notifications\WeeklyCompanySummaryNotification;
use App\Scopes\PublicJobScope;
use App\Services\JobCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ArtisanCommandsTest extends TestCase
{
    use RefreshDatabase;

    private function makeCompany(): array
    {
        $owner   = User::factory()->create(['role' => UserRole::Company]);
        $hr      = User::factory()->create(['role' => UserRole::Company]);
        $company = Company::create(['name' => 'Test Co', 'city' => 'Riyadh']);
        $company->users()->attach($owner->id, ['membership_role' => CompanyMembershipRole::Owner->value]);
        $company->users()->attach($hr->id,    ['membership_role' => CompanyMembershipRole::HR->value]);
        return [$owner, $hr, $company];
    }

    private function makeJob(Company $company, User $creator, array $attrs = []): JobListing
    {
        $job = new JobListing(array_merge([
            'title'           => 'Developer',
            'description'     => 'Write code.',
            'city'            => 'Riyadh',
            'employment_type' => EmploymentType::FullTime,
        ], $attrs));
        $job->company_id = $company->id;
        $job->created_by = $creator->id;
        $job->save();
        $job->refresh();
        return $job;
    }

    private function publishJob(JobListing $job, ?\Carbon\Carbon $deadline = null): JobListing
    {
        $job->status               = JobStatus::Published;
        $job->published_at         = now();
        $job->application_deadline = $deadline;
        $job->save();
        return $job;
    }

    private function seedApplication(JobListing $job, ?\Carbon\Carbon $createdAt = null): void
    {
        $user    = User::factory()->create(['role' => UserRole::Candidate]);
        $profile = CandidateProfile::create(['user_id' => $user->id]);
        $app = new Application();
        $app->job_listing_id       = $job->id;
        $app->candidate_profile_id = $profile->id;
        $app->status               = 'submitted';
        if ($createdAt) {
            $app->created_at = $createdAt;
            $app->updated_at = $createdAt;
        }
        $app->save();
    }

    // ── jobs:expire ─────────────────────────────────────────────────────────

    public function test_expire_command_marks_published_past_deadline_jobs_expired(): void
    {
        [$owner, , $company] = $this->makeCompany();
        $job = $this->makeJob($company, $owner);
        $this->publishJob($job, now()->subDay());

        $this->artisan('jobs:expire')->assertExitCode(0);

        $this->assertDatabaseHas('job_listings', [
            'id'     => $job->id,
            'status' => JobStatus::Expired->value,
        ]);
    }

    public function test_expire_command_does_not_change_jobs_with_future_deadlines(): void
    {
        [$owner, , $company] = $this->makeCompany();
        $job = $this->makeJob($company, $owner);
        $this->publishJob($job, now()->addDay());

        $this->artisan('jobs:expire')->assertExitCode(0);

        $this->assertDatabaseHas('job_listings', [
            'id'     => $job->id,
            'status' => JobStatus::Published->value,
        ]);
    }

    public function test_expire_command_does_not_change_jobs_without_deadlines(): void
    {
        [$owner, , $company] = $this->makeCompany();
        $job = $this->makeJob($company, $owner);
        $this->publishJob($job, null);

        $this->artisan('jobs:expire')->assertExitCode(0);

        $this->assertDatabaseHas('job_listings', [
            'id'     => $job->id,
            'status' => JobStatus::Published->value,
        ]);
    }

    public function test_expire_command_does_not_touch_draft_jobs(): void
    {
        [$owner, , $company] = $this->makeCompany();
        $job = $this->makeJob($company, $owner, ['application_deadline' => now()->subDay()]);
        $job->status = JobStatus::Draft;
        $job->save();

        $this->artisan('jobs:expire')->assertExitCode(0);

        $this->assertDatabaseHas('job_listings', [
            'id'     => $job->id,
            'status' => JobStatus::Draft->value,
        ]);
    }

    public function test_expire_command_does_not_touch_closed_jobs(): void
    {
        [$owner, , $company] = $this->makeCompany();
        $job = $this->makeJob($company, $owner);
        $job->status               = JobStatus::Closed;
        $job->application_deadline = now()->subDay();
        $job->save();

        $this->artisan('jobs:expire')->assertExitCode(0);

        $this->assertDatabaseHas('job_listings', [
            'id'     => $job->id,
            'status' => JobStatus::Closed->value,
        ]);
    }

    public function test_expire_command_invalidates_cache_when_jobs_expire(): void
    {
        Cache::forever(JobCache::VERSION, 5);

        [$owner, , $company] = $this->makeCompany();
        $job = $this->makeJob($company, $owner);
        $this->publishJob($job, now()->subDay());

        $this->artisan('jobs:expire')->assertExitCode(0);

        $this->assertGreaterThan(5, JobCache::version());
    }

    public function test_expire_command_does_not_invalidate_cache_when_nothing_expires(): void
    {
        Cache::forever(JobCache::VERSION, 5);

        $this->artisan('jobs:expire')->assertExitCode(0);

        $this->assertEquals(5, JobCache::version());
    }

    // ── companies:weekly-summary ────────────────────────────────────────────

    public function test_weekly_summary_sends_notification_to_owner_and_hr(): void
    {
        Notification::fake();

        [$owner, $hr, $company] = $this->makeCompany();
        $job = $this->makeJob($company, $owner);
        $this->publishJob($job);

        $this->seedApplication($job, now()->subDays(2));

        $this->artisan('companies:weekly-summary')->assertExitCode(0);

        Notification::assertSentTo([$owner, $hr], WeeklyCompanySummaryNotification::class);
    }

    public function test_weekly_summary_counts_only_applications_from_last_week(): void
    {
        Notification::fake();

        [$owner, , $company] = $this->makeCompany();
        $job = $this->makeJob($company, $owner);
        $this->publishJob($job);

        $this->seedApplication($job, now()->subDays(2));
        $this->seedApplication($job, now()->subDays(10));

        $this->artisan('companies:weekly-summary')->assertExitCode(0);

        Notification::assertSentTo($owner, WeeklyCompanySummaryNotification::class, function ($notification) {
            return $notification->jobSummaries[0]['applications'] === 1;
        });
    }

    public function test_weekly_summary_skips_companies_with_no_recent_applications(): void
    {
        Notification::fake();

        [$owner, $hr, $company] = $this->makeCompany();
        $job = $this->makeJob($company, $owner);
        $this->publishJob($job);

        $this->artisan('companies:weekly-summary')->assertExitCode(0);

        Notification::assertNotSentTo([$owner, $hr], WeeklyCompanySummaryNotification::class);
    }

    public function test_weekly_summary_notification_contains_job_title_and_count(): void
    {
        Notification::fake();

        [$owner, , $company] = $this->makeCompany();
        $job = $this->makeJob($company, $owner, ['title' => 'Laravel Engineer']);
        $this->publishJob($job);
        $this->seedApplication($job, now()->subDays(1));
        $this->seedApplication($job, now()->subDays(2));

        $this->artisan('companies:weekly-summary')->assertExitCode(0);

        Notification::assertSentTo($owner, WeeklyCompanySummaryNotification::class, function ($notification) {
            $summary = $notification->jobSummaries[0];
            return $summary['title'] === 'Laravel Engineer' && $summary['applications'] === 2;
        });
    }
}
