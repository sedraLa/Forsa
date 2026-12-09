<?php

namespace App\Observers;

use App\Models\JobListing;
use App\Scopes\PublicJobScope;
use App\Services\JobCache;
use Illuminate\Support\Str;

class JobListingObserver
{
    public function creating(JobListing $job): void
    {
        $job->slug = $this->uniqueSlug($job->title);
    }

    public function created(JobListing $job): void
    {
        JobCache::invalidate();
    }

    public function updated(JobListing $job): void
    {
        JobCache::invalidate();
    }

    public function deleted(JobListing $job): void
    {
        JobCache::invalidate();
    }

    private function uniqueSlug(string $title): string
    {
        $base = Str::slug($title);
        $slug = $base;
        $i    = 1;

        while (JobListing::withoutGlobalScope(PublicJobScope::class)->where('slug', $slug)->exists()) {
            $slug = $base . '-' . $i;
            $i++;
        }

        return $slug;
    }
}
