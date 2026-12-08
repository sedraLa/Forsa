<?php

namespace Tests\Feature;

use App\Enums\CompanyMembershipRole;
use App\Enums\EmploymentType;
use App\Enums\JobStatus;
use App\Enums\UserRole;
use App\Models\Company;
use App\Models\JobListing;
use App\Models\Skill;
use App\Models\User;
use App\Scopes\PublicJobScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PublicJobTest extends TestCase
{
    use RefreshDatabase;

    private function company(): Company
    {
        $user    = User::factory()->create(['role' => UserRole::Company]);
        $company = Company::create(['name' => 'Acme', 'city' => 'Riyadh']);
        $company->users()->attach($user->id, ['membership_role' => CompanyMembershipRole::Owner->value]);
        return $company;
    }

    private function job(Company $company, array $overrides = []): JobListing
    {
        $user = $company->users()->first();
        $job  = new JobListing(array_merge([
            'title'           => 'PHP Developer',
            'description'     => 'Write PHP code.',
            'city'            => 'Riyadh',
            'employment_type' => EmploymentType::FullTime,
            'status'          => JobStatus::Draft,
        ], $overrides));
        $job->company_id = $company->id;
        $job->created_by = $user->id;
        $job->save();
        $job->refresh();
        return $job;
    }

    private function publishedJob(Company $company, array $overrides = []): JobListing
    {
        $job = $this->job($company, $overrides);
        $job->withoutGlobalScope(PublicJobScope::class);
        $job->status     = JobStatus::Published;
        $job->published_at = now();
        $job->save();
        return $job;
    }

    public function test_guest_can_list_published_active_jobs(): void
    {
        $company = $this->company();
        $this->publishedJob($company);

        $this->getJson('/api/v1/jobs')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data');
    }

    public function test_guest_cannot_see_draft_jobs(): void
    {
        $company = $this->company();
        $this->job($company, ['status' => JobStatus::Draft]);

        $this->getJson('/api/v1/jobs')
            ->assertStatus(200)
            ->assertJsonCount(0, 'data');
    }

    public function test_guest_cannot_see_closed_jobs(): void
    {
        $company = $this->company();
        $job = $this->job($company);
        $job->withoutGlobalScope(PublicJobScope::class);
        $job->status = JobStatus::Closed;
        $job->save();

        $this->getJson('/api/v1/jobs')
            ->assertStatus(200)
            ->assertJsonCount(0, 'data');
    }

    public function test_guest_cannot_see_jobs_with_past_application_deadlines(): void
    {
        $company = $this->company();
        $job = $this->job($company);
        $job->status = JobStatus::Published;
        $job->published_at = now();
        $job->application_deadline = now()->subDay();
        $job->save();

        $this->getJson('/api/v1/jobs')
            ->assertStatus(200)
            ->assertJsonCount(0, 'data');
    }

    public function test_guest_can_view_active_job_by_slug(): void
    {
        $company = $this->company();
        $job     = $this->publishedJob($company);

        $this->getJson("/api/v1/jobs/{$job->slug}")
            ->assertStatus(200)
            ->assertJsonPath('job.slug', $job->slug)
            ->assertJsonStructure(['job' => ['id', 'title', 'skills', 'company']]);
    }

    public function test_guest_receives_404_for_non_public_job_slug(): void
    {
        $company = $this->company();
        $job     = $this->job($company);

        $this->getJson("/api/v1/jobs/{$job->slug}")
            ->assertStatus(404);
    }

    public function test_search_matches_job_title(): void
    {
        $company = $this->company();
        $this->publishedJob($company, ['title' => 'Laravel Engineer']);
        $this->publishedJob($company, ['title' => 'React Developer']);

        $this->getJson('/api/v1/jobs?search=Laravel')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Laravel Engineer');
    }

    public function test_search_matches_job_description(): void
    {
        $company = $this->company();
        $this->publishedJob($company, ['description' => 'Must know Docker and Kubernetes']);
        $this->publishedJob($company, ['description' => 'Write PHP code.']);

        $this->getJson('/api/v1/jobs?search=Docker')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data');
    }

    public function test_city_filter_works(): void
    {
        $company = $this->company();
        $this->publishedJob($company, ['city' => 'Jeddah']);
        $this->publishedJob($company, ['city' => 'Riyadh']);

        $this->getJson('/api/v1/jobs?city=Jeddah')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.city', 'Jeddah');
    }

    public function test_employment_type_filter_works(): void
    {
        $company = $this->company();
        $this->publishedJob($company, ['employment_type' => EmploymentType::Remote]);
        $this->publishedJob($company, ['employment_type' => EmploymentType::FullTime]);

        $this->getJson('/api/v1/jobs?employment_type=remote')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.employment_type', 'remote');
    }

    public function test_salary_filters_work(): void
    {
        $company = $this->company();
        $this->publishedJob($company, ['salary_min' => 3000, 'salary_max' => 5000]);
        $this->publishedJob($company, ['salary_min' => 8000, 'salary_max' => 12000]);

        $this->getJson('/api/v1/jobs?salary_min=2000&salary_max=6000')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data');
    }

    public function test_skills_filter_works(): void
    {
        $company = $this->company();
        $php     = Skill::create(['name' => 'PHP']);
        $vue     = Skill::create(['name' => 'Vue']);

        $job1 = $this->publishedJob($company, ['title' => 'PHP Job']);
        $job2 = $this->publishedJob($company, ['title' => 'Vue Job']);

        $job1->skills()->attach($php->id);
        $job2->skills()->attach($vue->id);

        $this->getJson("/api/v1/jobs?skills[]={$php->id}")
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'PHP Job');
    }

    public function test_multiple_skills_return_only_jobs_with_all_requested_skills(): void
    {
        $company = $this->company();
        $php     = Skill::create(['name' => 'PHP']);
        $mysql   = Skill::create(['name' => 'MySQL']);

        $job1 = $this->publishedJob($company, ['title' => 'PHP Only']);
        $job2 = $this->publishedJob($company, ['title' => 'PHP and MySQL']);

        $job1->skills()->attach($php->id);
        $job2->skills()->attach([$php->id, $mysql->id]);

        $this->getJson("/api/v1/jobs?skills[]={$php->id}&skills[]={$mysql->id}")
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'PHP and MySQL');
    }

    public function test_invalid_employment_type_returns_422(): void
    {
        $this->getJson('/api/v1/jobs?employment_type=invalid_type')
            ->assertStatus(422);
    }

    public function test_invalid_skill_id_returns_422(): void
    {
        $this->getJson('/api/v1/jobs?skills[]=99999')
            ->assertStatus(422);
    }

    public function test_negative_salary_returns_422(): void
    {
        $this->getJson('/api/v1/jobs?salary_min=-100')
            ->assertStatus(422);
    }

    public function test_pagination_works(): void
    {
        $company = $this->company();
        for ($i = 1; $i <= 20; $i++) {
            $this->publishedJob($company, ['title' => "Job {$i}"]);
        }

        $response = $this->getJson('/api/v1/jobs')->assertStatus(200);

        $this->assertCount(15, $response->json('data'));
        $this->assertEquals(20, $response->json('meta.total'));
    }

    public function test_company_management_endpoints_can_still_access_draft_jobs(): void
    {
        $user    = User::factory()->create(['role' => UserRole::Company]);
        $company = Company::create(['name' => 'Test Co', 'city' => 'Riyadh']);
        $company->users()->attach($user->id, ['membership_role' => CompanyMembershipRole::Owner->value]);

        $job = $this->job($company);

        Sanctum::actingAs($user);

        $this->getJson("/api/v1/companies/{$company->id}/jobs")
            ->assertStatus(200)
            ->assertJsonCount(1, 'data');

        $this->getJson("/api/v1/companies/{$company->id}/jobs/{$job->id}")
            ->assertStatus(200)
            ->assertJsonPath('job.status', JobStatus::Draft->value);
    }
}
