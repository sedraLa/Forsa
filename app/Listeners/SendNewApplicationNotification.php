<?php

namespace App\Listeners;

use App\Events\ApplicationCreated;
use App\Models\User;
use App\Notifications\NewApplicationNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;

class SendNewApplicationNotification implements ShouldQueue
{
    use InteractsWithQueue;

    public function handle(ApplicationCreated $event): void
    {
        $job = $event->application->jobListing;

        if (! $job || ! $job->company) {
            return;
        }

        $members = $job->company->users()
            ->wherePivotIn('membership_role', ['owner', 'hr'])
            ->get();

        foreach ($members as $member) {
            $member->notify(new NewApplicationNotification($event->application));
        }
    }
}
