<?php

namespace Tests\Feature;

use App\Enums\ApplicationStatus;
use App\Enums\CompanyMembershipRole;
use App\Enums\EmploymentType;
use App\Enums\JobStatus;
use App\Enums\UserRole;
use App\Events\ApplicationCreated;
use App\Events\ApplicationStatusChanged;
use App\Models\Application;
use App\Models\CandidateProfile;
use App\Models\Company;
use App\Models\JobListing;
use App\Models\User;
use App\Notifications\ApplicationStatusNotification;
use App\Notifications\NewApplicationNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class EventsNotificationsTest extends TestCase
{
    use RefreshDatabase;

    private function makeContext(): array
    {
        $owner   = User::factory()->create(['role' => UserRole::Company]);
        $hr      = User::factory()->create(['role' => UserRole::Company]);
        $company = Company::create(['name' => 'Acme', 'city' => 'Riyadh']);
        $company->users()->attach($owner->id, ['membership_role' => CompanyMembershipRole::Owner->value]);
        $company->users()->attach($hr->id,    ['membership_role' => CompanyMembershipRole::HR->value]);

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
        $job->refresh();

        $candidate = User::factory()->create(['role' => UserRole::Candidate]);
        $profile   = CandidateProfile::create(['user_id' => $candidate->id]);

        return [$owner, $hr, $company, $job, $candidate, $profile];
    }

    private function seedApplication(CandidateProfile $profile, JobListing $job, ?ApplicationStatus $status = null): Application
    {
        $app = new Application();
        $app->job_listing_id       = $job->id;
        $app->candidate_profile_id = $profile->id;
        $app->status               = $status ?? ApplicationStatus::Submitted;
        $app->save();
        return $app;
    }

    public function test_application_created_event_is_dispatched_on_submission(): void
    {
        [, , , $job, $candidate] = $this->makeContext();

        Event::fake();

        Sanctum::actingAs($candidate);

        $this->postJson("/api/v1/jobs/{$job->slug}/applications")
            ->assertStatus(201);

        Event::assertDispatched(ApplicationCreated::class, function ($event) use ($job) {
            return $event->application->job_listing_id === $job->id;
        });
    }

    public function test_application_created_event_not_dispatched_on_duplicate(): void
    {
        [, , , $job, $candidate, $profile] = $this->makeContext();

        $this->seedApplication($profile, $job);

        Event::fake();

        Sanctum::actingAs($candidate);

        $this->postJson("/api/v1/jobs/{$job->slug}/applications")
            ->assertStatus(409);

        Event::assertNotDispatched(ApplicationCreated::class);
    }

    public function test_status_changed_event_is_dispatched_on_company_status_change(): void
    {
        [$owner, , $company, $job, , $profile] = $this->makeContext();
        $app = $this->seedApplication($profile, $job);

        Event::fake();

        Sanctum::actingAs($owner);

        $this->patchJson("/api/v1/companies/{$company->id}/jobs/{$job->id}/applications/{$app->id}/status", [
            'status' => 'reviewing',
        ])->assertStatus(200);

        Event::assertDispatched(ApplicationStatusChanged::class, function ($event) {
            return $event->oldStatus === 'submitted' && $event->newStatus === 'reviewing';
        });
    }

    public function test_status_changed_event_is_dispatched_on_withdrawal(): void
    {
        [, , , $job, $candidate, $profile] = $this->makeContext();
        $app = $this->seedApplication($profile, $job);

        Event::fake();

        Sanctum::actingAs($candidate);

        $this->patchJson("/api/v1/candidate/applications/{$app->id}/withdraw")
            ->assertStatus(200);

        Event::assertDispatched(ApplicationStatusChanged::class, function ($event) {
            return $event->oldStatus === 'submitted' && $event->newStatus === 'withdrawn';
        });
    }

    public function test_no_status_event_dispatched_when_status_unchanged(): void
    {
        [$owner, , $company, $job, , $profile] = $this->makeContext();
        $app = $this->seedApplication($profile, $job, ApplicationStatus::Reviewing);

        Event::fake();

        Sanctum::actingAs($owner);

        $this->patchJson("/api/v1/companies/{$company->id}/jobs/{$job->id}/applications/{$app->id}/status", [
            'status' => 'reviewing',
        ])->assertStatus(200);

        Event::assertNotDispatched(ApplicationStatusChanged::class);
    }

    public function test_company_owner_receives_new_application_notification(): void
    {
        Notification::fake();

        [$owner, , , $job, $candidate] = $this->makeContext();

        Sanctum::actingAs($candidate);
        $this->postJson("/api/v1/jobs/{$job->slug}/applications")->assertStatus(201);

        Notification::assertSentTo([$owner], NewApplicationNotification::class);
    }

    public function test_company_hr_receives_new_application_notification(): void
    {
        Notification::fake();

        [, $hr, , $job, $candidate] = $this->makeContext();

        Sanctum::actingAs($candidate);
        $this->postJson("/api/v1/jobs/{$job->slug}/applications")->assertStatus(201);

        Notification::assertSentTo([$hr], NewApplicationNotification::class);
    }

    public function test_candidate_receives_accepted_notification(): void
    {
        Notification::fake();

        [$owner, , $company, $job, $candidate, $profile] = $this->makeContext();
        $app = $this->seedApplication($profile, $job, ApplicationStatus::Reviewing);

        Sanctum::actingAs($owner);
        $this->patchJson("/api/v1/companies/{$company->id}/jobs/{$job->id}/applications/{$app->id}/status", [
            'status' => 'accepted',
        ])->assertStatus(200);

        Notification::assertSentTo([$candidate], ApplicationStatusNotification::class, function ($notification) {
            return $notification->status === 'accepted';
        });
    }

    public function test_candidate_receives_rejected_notification(): void
    {
        Notification::fake();

        [$owner, , $company, $job, $candidate, $profile] = $this->makeContext();
        $app = $this->seedApplication($profile, $job);

        Sanctum::actingAs($owner);
        $this->patchJson("/api/v1/companies/{$company->id}/jobs/{$job->id}/applications/{$app->id}/status", [
            'status' => 'rejected',
        ])->assertStatus(200);

        Notification::assertSentTo([$candidate], ApplicationStatusNotification::class, function ($notification) {
            return $notification->status === 'rejected';
        });
    }

    public function test_candidate_does_not_receive_notification_for_reviewing_status(): void
    {
        Notification::fake();

        [$owner, , $company, $job, $candidate, $profile] = $this->makeContext();
        $app = $this->seedApplication($profile, $job);

        Sanctum::actingAs($owner);
        $this->patchJson("/api/v1/companies/{$company->id}/jobs/{$job->id}/applications/{$app->id}/status", [
            'status' => 'reviewing',
        ])->assertStatus(200);

        Notification::assertNotSentTo([$candidate], ApplicationStatusNotification::class);
    }

    public function test_withdrawal_does_not_trigger_status_notification(): void
    {
        Notification::fake();

        [, , , $job, $candidate, $profile] = $this->makeContext();
        $app = $this->seedApplication($profile, $job);

        Sanctum::actingAs($candidate);
        $this->patchJson("/api/v1/candidate/applications/{$app->id}/withdraw")
            ->assertStatus(200);

        Notification::assertNotSentTo([$candidate], ApplicationStatusNotification::class);
    }

    public function test_notifications_implement_should_queue(): void
    {
        $newApp = new NewApplicationNotification($this->createMock(Application::class));
        $this->assertInstanceOf(\Illuminate\Contracts\Queue\ShouldQueue::class, $newApp);

        $statusNotif = new ApplicationStatusNotification($this->createMock(Application::class), 'accepted');
        $this->assertInstanceOf(\Illuminate\Contracts\Queue\ShouldQueue::class, $statusNotif);
    }

    public function test_new_application_notification_database_payload(): void
    {
        [$owner, , , $job, $candidate] = $this->makeContext();

        Sanctum::actingAs($candidate);
        $this->postJson("/api/v1/jobs/{$job->slug}/applications")->assertStatus(201);

        $this->assertDatabaseHas('notifications', [
            'type'            => NewApplicationNotification::class,
            'notifiable_type' => User::class,
            'notifiable_id'   => $owner->id,
        ]);

        $notification = User::find($owner->id)
            ->notifications()
            ->where('type', NewApplicationNotification::class)
            ->first();

        $data = $notification->data;
        if (is_string($data)) {
            $data = json_decode($data, true);
        }
        $this->assertEquals($job->title, $data['job_title']);
        $this->assertArrayHasKey('application_id', $data);
        $this->assertArrayHasKey('candidate_name', $data);
    }
}
