<?php

namespace App\Services;

use App\Enums\ApplicationStatus;
use App\Events\ApplicationCreated;
use App\Events\ApplicationStatusChanged;
use App\Exceptions\DuplicateApplicationException;
use App\Exceptions\InvalidStatusTransitionException;
use App\Models\ActivityLog;
use App\Models\Application;
use App\Models\CandidateProfile;
use App\Models\JobListing;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class ApplicationService
{
    private const TRANSITIONS = [
        'submitted' => ['reviewing', 'rejected'],
        'reviewing' => ['interview', 'accepted', 'rejected'],
        'interview' => ['accepted', 'rejected'],
        'accepted' => [],
        'rejected' => [],
        'withdrawn' => [],
    ];

    private const COMPANY_SETTABLE = ['reviewing', 'interview', 'accepted', 'rejected'];

    public function apply(CandidateProfile $profile, JobListing $job, ?string $coverLetter): Application
    {
        try {
            $application = new Application(['cover_letter' => $coverLetter]);
            $application->job_listing_id      = $job->id;
            $application->candidate_profile_id = $profile->id;
            $application->status               = ApplicationStatus::Submitted;

            DB::transaction(function () use ($application, $job) {
                $application->save();

                DB::afterCommit(function () use ($application, $job) {
                    ApplicationCreated::dispatch($application);
                });
            });

            return $application;
        } catch (UniqueConstraintViolationException) {
            throw new DuplicateApplicationException();
        }
    }

    public function changeStatus(Application $application, ApplicationStatus $new, User $causer): Application
    {
        if (! in_array($new->value, self::COMPANY_SETTABLE, true)) {
            throw new InvalidStatusTransitionException('لا يمكن للشركة تعيين هذه الحالة.');
        }

        $current = $application->status->value;
        $allowed = self::TRANSITIONS[$current] ?? [];

        if ($new->value === $current) {
            return $application;
        }

        if (! in_array($new->value, $allowed, true)) {
            throw new InvalidStatusTransitionException('لا يمكن الانتقال من هذه الحالة إلى الحالة المطلوبة.');
        }

        return $this->saveWithLog($application, $new, $causer);
    }

    public function withdraw(Application $application, User $causer): Application
    {
        $withdrawable = ['submitted', 'reviewing', 'interview'];

        if (! in_array($application->status->value, $withdrawable, true)) {
            throw new InvalidStatusTransitionException('لا يمكن سحب هذا الطلب في حالته الحالية.');
        }

        return $this->saveWithLog($application, ApplicationStatus::Withdrawn, $causer);
    }

    private function saveWithLog(Application $application, ApplicationStatus $new, User $causer): Application
    {
        $current = $application->status->value;

        DB::transaction(function () use ($application, $new, $current, $causer) {
            $application->status = $new;
            $application->save();

            ActivityLog::create([
                'causer_id'    => $causer->id,
                'subject_type' => Application::class,
                'subject_id'   => $application->id,
                'event'        => 'status_changed',
                'old_values'   => ['status' => $current],
                'new_values'   => ['status' => $new->value],
            ]);

            DB::afterCommit(function () use ($application, $current, $new) {
                ApplicationStatusChanged::dispatch($application, $current, $new->value);
            });
        });

        return $application;
    }
}
