<?php

namespace App\Providers;

use App\Models\JobListing;
use App\Observers\JobListingObserver;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        JobListing::observe(JobListingObserver::class);
    }
}
