<?php

namespace App\Console\Commands;

use App\Enums\JobStatus;
use App\Models\Company;
use App\Notifications\WeeklyCompanySummaryNotification;
use App\Scopes\PublicJobScope;
use Illuminate\Console\Command;

class SendWeeklyCompanySummary extends Command
{
    protected $signature   = 'companies:weekly-summary';
    protected $description = 'Send weekly application summary to company owners and HR members';

    public function handle(): int
    {
        $from = now()->subWeek()->startOfDay();
        $to   = now()->endOfDay();

        Company::with(['users' => fn($q) => $q->wherePivotIn('membership_role', ['owner', 'hr'])])
            ->chunk(50, function ($companies) use ($from, $to) {
                foreach ($companies as $company) {
                    $this->processCompany($company, $from, $to);
                }
            });

        $this->info('Weekly summaries sent.');

        return self::SUCCESS;
    }

    private function processCompany(Company $company, \Carbon\Carbon $from, \Carbon\Carbon $to): void
    {
        $jobs = $company->jobListings()
            ->withoutGlobalScope(PublicJobScope::class)
            ->whereIn('status', [JobStatus::Published->value, JobStatus::Expired->value])
            ->withCount([
                'applications as weekly_applications' => fn($q) => $q->whereBetween('created_at', [$from, $to]),
            ])
            ->get();

        $summaries = $jobs
            ->filter(fn($job) => $job->weekly_applications > 0)
            ->map(fn($job) => [
                'job_id'        => $job->id,
                'title'         => $job->title,
                'applications'  => $job->weekly_applications,
            ])
            ->values()
            ->all();

        if (empty($summaries)) {
            return;
        }

        $period = $from->toDateString() . ' — ' . $to->toDateString();

        foreach ($company->users as $member) {
            $member->notify(new WeeklyCompanySummaryNotification(
                $company->name,
                $summaries,
                $period,
            ));
        }
    }
}
