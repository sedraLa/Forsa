<?php

namespace Tests\Unit;

use App\Services\JobCache;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class JobCacheTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    public function test_version_returns_1_when_no_key_exists(): void
    {
        $this->assertEquals(1, JobCache::version());
    }

    public function test_invalidate_increments_version(): void
    {
        Cache::put(JobCache::VERSION, 5);
        JobCache::invalidate();
        $this->assertEquals(6, JobCache::version());
    }

    public function test_multiple_invalidations_increment_sequentially(): void
    {
        Cache::put(JobCache::VERSION, 10);
        JobCache::invalidate();
        JobCache::invalidate();
        JobCache::invalidate();
        $this->assertEquals(13, JobCache::version());
    }

    public function test_listing_key_includes_version(): void
    {
        $key = JobCache::listingKey([]);
        $this->assertStringContainsString('jobs_v' . JobCache::version(), $key);
    }

    public function test_listing_key_changes_after_invalidation(): void
    {
        Cache::put(JobCache::VERSION, 3);
        $before = JobCache::listingKey([]);
        JobCache::invalidate();
        $after = JobCache::listingKey([]);
        $this->assertNotEquals($before, $after);
    }

    public function test_listing_key_differs_for_different_params(): void
    {
        $k1 = JobCache::listingKey(['city' => 'Riyadh']);
        $k2 = JobCache::listingKey(['city' => 'Jeddah']);
        $this->assertNotEquals($k1, $k2);
    }

    public function test_listing_key_is_stable_for_same_params_regardless_of_order(): void
    {
        $k1 = JobCache::listingKey(['city' => 'Riyadh', 'page' => 1]);
        $k2 = JobCache::listingKey(['page' => 1, 'city' => 'Riyadh']);
        $this->assertEquals($k1, $k2);
    }

    public function test_detail_key_includes_slug_and_version(): void
    {
        $key = JobCache::detailKey('php-developer');
        $this->assertStringContainsString('jobs_v', $key);
        $this->assertStringContainsString('php-developer', $key);
    }

    public function test_detail_key_differs_for_different_slugs(): void
    {
        $k1 = JobCache::detailKey('php-developer');
        $k2 = JobCache::detailKey('laravel-engineer');
        $this->assertNotEquals($k1, $k2);
    }

    public function test_detail_key_changes_after_invalidation(): void
    {
        Cache::put(JobCache::VERSION, 3);
        $before = JobCache::detailKey('php-developer');
        JobCache::invalidate();
        $after = JobCache::detailKey('php-developer');
        $this->assertNotEquals($before, $after);
    }
}
