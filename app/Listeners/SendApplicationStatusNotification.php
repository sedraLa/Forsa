<?php

namespace App\Listeners;

use App\Events\ApplicationStatusChanged;
use App\Notifications\ApplicationStatusNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;

class SendApplicationStatusNotification implements ShouldQueue
{
    use InteractsWithQueue;

    public function handle(ApplicationStatusChanged $event): void
    {
        if (! in_array($event->newStatus, ['accepted', 'rejected'], true)) {
            return;
        }

        $candidate = $event->application->candidateProfile?->user;

        if (! $candidate) {
            return;
        }

        $candidate->notify(new ApplicationStatusNotification(
            $event->application,
            $event->newStatus
        ));
    }
}
