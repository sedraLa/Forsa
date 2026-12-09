<?php

namespace App\Notifications;

use App\Models\Application;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class NewApplicationNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Application $application)
    {
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        $candidate = $this->application->candidateProfile?->user;

        return [
            'application_id' => $this->application->id,
            'job_title'      => $this->application->jobListing?->title,
            'job_id'         => $this->application->job_listing_id,
            'candidate_name' => $candidate?->name,
        ];
    }
}
