<?php

namespace Tests\Unit;

use App\Enums\ApplicationStatus;
use App\Enums\CompanyMembershipRole;
use App\Enums\EmploymentType;
use App\Enums\JobStatus;
use App\Enums\UserRole;
use App\Exceptions\DuplicateApplicationException;
use App\Exceptions\InvalidStatusTransitionException;
use App\Models\Application;
use App\Models\CandidateProfile;
use App\Models\Company;
use App\Models\JobListing;
use App\Models\User;
use App\Services\ApplicationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApplicationServiceTest extends TestCase
{
    use RefreshDatabase;

    private ApplicationService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new ApplicationService();
    }

    private function makeJob(): array
    {
        $owner   = User::factory()->create(['role' => UserRole::Company]);
        $company = Company::create(['name' => 'Co', 'city' => 'Riyadh']);
        $company->users()->attach($owner->id, ['membership_role' => CompanyMembershipRole::Owner->value]);

        $job = new JobListing([
            'title'           => 'Dev',
            'description'     => 'Code.',
            'city'            => 'Riyadh',
            'employment_type' => EmploymentType::FullTime,
        ]);
        $job->company_id   = $company->id;
        $job->created_by   = $owner->id;
        $job->status       = JobStatus::Published;
        $job->published_at = now();
        $job->save();
        $job->refresh();

        return [$job, $owner];
    }

    private function makeProfile(): array
    {
        $user    = User::factory()->create(['role' => UserRole::Candidate]);
        $profile = CandidateProfile::create(['user_id' => $user->id]);
        return [$user, $profile];
    }

    private function seedApp(CandidateProfile $profile, JobListing $job, ApplicationStatus $status): Application
    {
        $app = new Application();
        $app->job_listing_id       = $job->id;
        $app->candidate_profile_id = $profile->id;
        $app->status               = $status;
        $app->save();
        return $app;
    }

    public function test_apply_creates_submitted_application(): void
    {
        [$job]      = $this->makeJob();
        [$user, $profile] = $this->makeProfile();

        $application = $this->service->apply($profile, $job, 'Cover letter.');

        $this->assertEquals(ApplicationStatus::Submitted, $application->status);
        $this->assertEquals($job->id, $application->job_listing_id);
        $this->assertEquals($profile->id, $application->candidate_profile_id);
        $this->assertEquals('Cover letter.', $application->cover_letter);
    }

    public function test_apply_works_with_null_cover_letter(): void
    {
        [$job]      = $this->makeJob();
        [$user, $profile] = $this->makeProfile();

        $application = $this->service->apply($profile, $job, null);

        $this->assertNull($application->cover_letter);
        $this->assertEquals(ApplicationStatus::Submitted, $application->status);
    }

    public function test_apply_throws_on_duplicate(): void
    {
        [$job]      = $this->makeJob();
        [$user, $profile] = $this->makeProfile();

        $this->service->apply($profile, $job, null);

        $this->expectException(DuplicateApplicationException::class);
        $this->service->apply($profile, $job, null);
    }

    public function test_change_status_from_submitted_to_reviewing(): void
    {
        [$job, $owner] = $this->makeJob();
        [$user, $profile] = $this->makeProfile();
        $app = $this->seedApp($profile, $job, ApplicationStatus::Submitted);

        $result = $this->service->changeStatus($app, ApplicationStatus::Reviewing, $owner);

        $this->assertEquals(ApplicationStatus::Reviewing, $result->status);
    }

    public function test_change_status_interview_to_accepted(): void
    {
        [$job, $owner] = $this->makeJob();
        [$user, $profile] = $this->makeProfile();
        $app = $this->seedApp($profile, $job, ApplicationStatus::Interview);

        $result = $this->service->changeStatus($app, ApplicationStatus::Accepted, $owner);

        $this->assertEquals(ApplicationStatus::Accepted, $result->status);
    }

    public function test_change_status_interview_to_rejected(): void
    {
        [$job, $owner] = $this->makeJob();
        [$user, $profile] = $this->makeProfile();
        $app = $this->seedApp($profile, $job, ApplicationStatus::Interview);

        $result = $this->service->changeStatus($app, ApplicationStatus::Rejected, $owner);

        $this->assertEquals(ApplicationStatus::Rejected, $result->status);
    }

    public function test_change_status_same_status_returns_unchanged(): void
    {
        [$job, $owner] = $this->makeJob();
        [$user, $profile] = $this->makeProfile();
        $app = $this->seedApp($profile, $job, ApplicationStatus::Reviewing);

        $result = $this->service->changeStatus($app, ApplicationStatus::Reviewing, $owner);

        $this->assertEquals(ApplicationStatus::Reviewing, $result->status);
        $this->assertDatabaseCount('activity_logs', 0);
    }

    public function test_change_status_throws_for_forbidden_status(): void
    {
        [$job, $owner] = $this->makeJob();
        [$user, $profile] = $this->makeProfile();
        $app = $this->seedApp($profile, $job, ApplicationStatus::Submitted);

        $this->expectException(InvalidStatusTransitionException::class);
        $this->service->changeStatus($app, ApplicationStatus::Withdrawn, $owner);
    }

    public function test_change_status_throws_for_invalid_transition(): void
    {
        [$job, $owner] = $this->makeJob();
        [$user, $profile] = $this->makeProfile();
        $app = $this->seedApp($profile, $job, ApplicationStatus::Submitted);

        $this->expectException(InvalidStatusTransitionException::class);
        $this->service->changeStatus($app, ApplicationStatus::Accepted, $owner);
    }

    public function test_change_status_throws_from_terminal_accepted(): void
    {
        [$job, $owner] = $this->makeJob();
        [$user, $profile] = $this->makeProfile();
        $app = $this->seedApp($profile, $job, ApplicationStatus::Accepted);

        $this->expectException(InvalidStatusTransitionException::class);
        $this->service->changeStatus($app, ApplicationStatus::Reviewing, $owner);
    }

    public function test_withdraw_from_submitted(): void
    {
        [$job]      = $this->makeJob();
        [$user, $profile] = $this->makeProfile();
        $app = $this->seedApp($profile, $job, ApplicationStatus::Submitted);

        $result = $this->service->withdraw($app, $user);

        $this->assertEquals(ApplicationStatus::Withdrawn, $result->status);
    }

    public function test_withdraw_from_reviewing(): void
    {
        [$job]      = $this->makeJob();
        [$user, $profile] = $this->makeProfile();
        $app = $this->seedApp($profile, $job, ApplicationStatus::Reviewing);

        $result = $this->service->withdraw($app, $user);

        $this->assertEquals(ApplicationStatus::Withdrawn, $result->status);
    }

    public function test_withdraw_from_interview(): void
    {
        [$job]      = $this->makeJob();
        [$user, $profile] = $this->makeProfile();
        $app = $this->seedApp($profile, $job, ApplicationStatus::Interview);

        $result = $this->service->withdraw($app, $user);

        $this->assertEquals(ApplicationStatus::Withdrawn, $result->status);
    }

    public function test_withdraw_throws_from_accepted(): void
    {
        [$job]      = $this->makeJob();
        [$user, $profile] = $this->makeProfile();
        $app = $this->seedApp($profile, $job, ApplicationStatus::Accepted);

        $this->expectException(InvalidStatusTransitionException::class);
        $this->service->withdraw($app, $user);
    }

    public function test_withdraw_throws_when_already_withdrawn(): void
    {
        [$job]      = $this->makeJob();
        [$user, $profile] = $this->makeProfile();
        $app = $this->seedApp($profile, $job, ApplicationStatus::Withdrawn);

        $this->expectException(InvalidStatusTransitionException::class);
        $this->service->withdraw($app, $user);
    }

    public function test_change_status_creates_activity_log(): void
    {
        [$job, $owner] = $this->makeJob();
        [$user, $profile] = $this->makeProfile();
        $app = $this->seedApp($profile, $job, ApplicationStatus::Submitted);

        $this->service->changeStatus($app, ApplicationStatus::Reviewing, $owner);

        $this->assertDatabaseHas('activity_logs', [
            'subject_id'   => $app->id,
            'subject_type' => Application::class,
            'event'        => 'status_changed',
            'causer_id'    => $owner->id,
        ]);
    }
}
