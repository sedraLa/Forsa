<?php

namespace App\Http\Controllers\Company;

use App\Exceptions\InvalidStatusTransitionException;
use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateApplicationStatusRequest;
use App\Http\Resources\ApplicationResource;
use App\Models\Application;
use App\Models\Company;
use App\Models\JobListing;
use App\Scopes\PublicJobScope;
use App\Services\ApplicationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

class CompanyApplicationController extends Controller
{
    public function __construct(private ApplicationService $service) {}

    private function memberOf(Company $company): bool
    {
        return Auth::user()->companies->contains($company);
    }

    private function findJob(Company $company, int $jobId): ?JobListing
    {
        return JobListing::withoutGlobalScope(PublicJobScope::class)
            ->where('id', $jobId)
            ->where('company_id', $company->id)
            ->first();
    }

    public function index(Company $company, int $jobId): JsonResponse
    {
        if (! $this->memberOf($company)) {
            return response()->json(['message' => 'ليس لديك صلاحية للوصول إلى هذه الشركة.'], 403);
        }

        $job = $this->findJob($company, $jobId);
        if (! $job) {
            return response()->json(['message' => 'هذه الوظيفة غير موجودة.'], 404);
        }

        $applications = $job->applications()
            ->with(['candidateProfile.user', 'candidateProfile.attachments', 'jobListing.company', 'jobListing.skills'])
            ->latest()
            ->paginate(15);

        return response()->json(
            ApplicationResource::collection($applications)->response()->getData(true)
        );
    }

    public function show(Company $company, int $jobId, int $applicationId): JsonResponse
    {
        if (! $this->memberOf($company)) {
            return response()->json(['message' => 'ليس لديك صلاحية للوصول إلى هذه الشركة.'], 403);
        }

        $job = $this->findJob($company, $jobId);
        if (! $job) {
            return response()->json(['message' => 'هذه الوظيفة غير موجودة.'], 404);
        }

        $application = Application::where('id', $applicationId)
            ->where('job_listing_id', $job->id)
            ->first();

        if (! $application) {
            return response()->json(['message' => 'هذا الطلب غير موجود.'], 404);
        }

        $application->load(['candidateProfile.user', 'candidateProfile.attachments', 'jobListing.company', 'jobListing.skills']);

        return response()->json([
            'application' => new ApplicationResource($application),
        ]);
    }

    public function updateStatus(UpdateApplicationStatusRequest $request, Company $company, int $jobId, int $applicationId): JsonResponse
    {
        if (! $this->memberOf($company)) {
            return response()->json(['message' => 'ليس لديك صلاحية للوصول إلى هذه الشركة.'], 403);
        }

        $job = $this->findJob($company, $jobId);
        if (! $job) {
            return response()->json(['message' => 'هذه الوظيفة غير موجودة.'], 404);
        }

        $application = Application::where('id', $applicationId)
            ->where('job_listing_id', $job->id)
            ->first();

        if (! $application) {
            return response()->json(['message' => 'هذا الطلب غير موجود.'], 404);
        }

        try {
            $application = $this->service->changeStatus(
                $application,
                $request->enum('status', \App\Enums\ApplicationStatus::class),
                Auth::user()
            );
        } catch (InvalidStatusTransitionException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $application->load(['candidateProfile.user', 'candidateProfile.attachments', 'jobListing.company', 'jobListing.skills']);

        return response()->json([
            'message'     => 'تم تحديث حالة الطلب بنجاح.',
            'application' => new ApplicationResource($application),
        ]);
    }
}
