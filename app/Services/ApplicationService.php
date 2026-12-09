<?php

namespace App\Services;

use App\Enums\ApplicationStatus;
use App\Models\Application;
use App\Models\CandidateProfile;
use App\Models\JobListing;
use Illuminate\Database\UniqueConstraintViolationException;

class ApplicationService
{
    public function apply(CandidateProfile $profile, JobListing $job, ?string $coverLetter): Application
    {
        try {
            $application = new Application(['cover_letter' => $coverLetter]);
            $application->job_listing_id      = $job->id;
            $application->candidate_profile_id = $profile->id;
            $application->status               = ApplicationStatus::Submitted;
            $application->save();

            return $application;
        } catch (UniqueConstraintViolationException) {
            throw new \App\Exceptions\DuplicateApplicationException();
        }
    }
}
