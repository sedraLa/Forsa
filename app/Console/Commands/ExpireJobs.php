<?php

namespace App\Console\Commands;

use App\Enums\JobStatus;
use App\Models\JobListing;
use App\Services\JobCache;
use App\Scopes\PublicJobScope;
use Illuminate\Console\Command;

class ExpireJobs extends Command
{
    protected $signature   = 'jobs:expire';
    protected $description = 'Mark published jobs with passed deadlines as expired';

    public function handle(): int
    {
        $count = JobListing::withoutGlobalScope(PublicJobScope::class)
            ->where('status', JobStatus::Published->value)
            ->whereNotNull('application_deadline')
            ->where('application_deadline', '<', now())
            ->update(['status' => JobStatus::Expired->value]);

        if ($count > 0) {
            JobCache::invalidate();
            $this->info("Expired {$count} job(s).");
        } else {
            $this->info('No jobs to expire.');
        }

        return self::SUCCESS;
    }
}
