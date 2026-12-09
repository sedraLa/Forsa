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
use App\Services\JobCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PublicJobCacheTest extends TestCase
{
    use RefreshDatabase;

    private function company(): Company
    {
        $user    = User::factory()->create(['role' => UserRole::Company]);
        $company = Company::create(['name' => 'Test Co', 'city' => 'Riyadh']);
        $company->users()->attach($user->id, ['membership_role' => CompanyMembershipRole::Owner->value]);
        return $company;
    }

    private function publishedJob(Company $company, array $overrides = []): JobListing
    {
        $user = $company->users()->first();
        $job  = new JobListing(array_merge([
            'title'           => 'Developer',
            'description'     => 'Write code.',
            'city'            => 'Riyadh',
            'employment_type' => EmploymentType::FullTime,
        ], $overrides));
        $job->company_id  = $company->id;
        $job->created_by  = $user->id;
        $job->status      = JobStatus::Published;
        $job->published_at = now();
        $job->save();
        $job->refresh();
        return $job;
    }

    public function test_repeated_requests_with_same_filters_use_cached_result(): void
    {
        $company = $this->company();
        $this->publishedJob($company);

        $this->getJson('/api/v1/jobs')->assertStatus(200)->assertJsonCount(1, 'data');

        $listingKey = JobCache::listingKey([]);
        $this->assertTrue(Cache::has($listingKey));

        $this->getJson('/api/v1/jobs')->assertStatus(200)->assertJsonCount(1, 'data');
    }

    public function test_different_filters_produce_different_cache_entries(): void
    {
        $company = $this->company();
        $this->publishedJob($company, ['city' => 'Jeddah']);
        $this->publishedJob($company, ['city' => 'Riyadh']);

        $keyAll    = JobCache::listingKey([]);
        $keyJeddah = JobCache::listingKey(['city' => 'Jeddah']);

        $this->assertNotEquals($keyAll, $keyJeddah);

        $this->getJson('/api/v1/jobs')->assertStatus(200)->assertJsonCount(2, 'data');
        $this->getJson('/api/v1/jobs?city=Jeddah')->assertStatus(200)->assertJsonCount(1, 'data');

        $this->assertTrue(Cache::has($keyAll));
        $this->assertTrue(Cache::has($keyJeddah));
    }

    public function test_different_pages_produce_different_cache_entries(): void
    {
        $keyPage1 = JobCache::listingKey(['page' => 1]);
        $keyPage2 = JobCache::listingKey(['page' => 2]);

        $this->assertNotEquals($keyPage1, $keyPage2);
    }

    public function test_job_detail_is_cached_separately_by_slug(): void
    {
        $company = $this->company();
        $job1    = $this->publishedJob($company, ['title' => 'Job One']);
        $job2    = $this->publishedJob($company, ['title' => 'Job Two']);

        $key1 = JobCache::detailKey($job1->slug);
        $key2 = JobCache::detailKey($job2->slug);

        $this->assertNotEquals($key1, $key2);

        $this->getJson("/api/v1/jobs/{$job1->slug}")->assertStatus(200);
        $this->getJson("/api/v1/jobs/{$job2->slug}")->assertStatus(200);

        $this->assertTrue(Cache::has($key1));
        $this->assertTrue(Cache::has($key2));
    }

    public function test_updating_a_job_invalidates_cache(): void
    {
        $company = $this->company();
        $job     = $this->publishedJob($company);

        $this->getJson('/api/v1/jobs')->assertStatus(200);
        $this->getJson("/api/v1/jobs/{$job->slug}")->assertStatus(200);

        $listingKeyBefore = JobCache::listingKey([]);
        $detailKeyBefore  = JobCache::detailKey($job->slug);

        $this->assertTrue(Cache::has($listingKeyBefore));
        $this->assertTrue(Cache::has($detailKeyBefore));

        $versionBefore = JobCache::version();

        $user = $company->users()->first();
        Sanctum::actingAs($user);
        $this->putJson("/api/v1/companies/{$company->id}/jobs/{$job->id}", [
            'title' => 'Updated Title',
        ])->assertStatus(200);

        $this->assertGreaterThan($versionBefore, JobCache::version());

        $listingKeyAfter = JobCache::listingKey([]);
        $detailKeyAfter  = JobCache::detailKey($job->slug);

        $this->assertNotEquals($listingKeyBefore, $listingKeyAfter);
        $this->assertNotEquals($detailKeyBefore, $detailKeyAfter);
    }

    public function test_updating_job_skills_invalidates_cache(): void
    {
        $company = $this->company();
        $job     = $this->publishedJob($company);
        $skill   = Skill::create(['name' => 'PHP']);

        $this->getJson('/api/v1/jobs')->assertStatus(200);

        $keyBefore     = JobCache::listingKey([]);
        $versionBefore = JobCache::version();

        $this->assertTrue(Cache::has($keyBefore));

        $user = $company->users()->first();
        Sanctum::actingAs($user);
        $this->putJson("/api/v1/companies/{$company->id}/jobs/{$job->id}/skills", [
            'skills' => [$skill->id],
        ])->assertStatus(200);

        $this->assertGreaterThan($versionBefore, JobCache::version());

        $keyAfter = JobCache::listingKey([]);
        $this->assertNotEquals($keyBefore, $keyAfter);
    }
}
