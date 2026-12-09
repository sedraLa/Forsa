<?php

namespace App\Http\Controllers\Company;

use App\Enums\JobStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreJobListingRequest;
use App\Http\Requests\SyncJobSkillsRequest;
use App\Http\Requests\UpdateJobListingRequest;
use App\Http\Resources\JobListingResource;
use App\Models\Company;
use App\Models\JobListing;
use App\Scopes\PublicJobScope;
use App\Services\JobCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

class JobListingController extends Controller
{
    private function memberOf(Company $company): bool
    {
        return Auth::user()->companies->contains($company);
    }

    private function belongsTo(Company $company, JobListing $job): bool
    {
        return $job->company_id === $company->id;
    }

    public function index(Company $company): JsonResponse
    {
        if (! $this->memberOf($company)) {
            return response()->json(['message' => 'ليس لديك صلاحية للوصول إلى هذه الشركة.'], 403);
        }

        $jobs = $company->jobListings()->withoutGlobalScope(PublicJobScope::class)->with('skills')->latest()->paginate(15);

        return response()->json(JobListingResource::collection($jobs)->response()->getData(true));
    }

    public function store(StoreJobListingRequest $request, Company $company): JsonResponse
    {
        if (! $this->memberOf($company)) {
            return response()->json(['message' => 'ليس لديك صلاحية للوصول إلى هذه الشركة.'], 403);
        }

        $job = new JobListing(array_merge($request->validated(), [
            'status' => JobStatus::Draft,
        ]));
        $job->company_id = $company->id;
        $job->created_by = Auth::id();
        $job->save();
        $job->refresh();
        $job->load('skills');

        return response()->json([
            'message' => 'تم إنشاء الوظيفة بنجاح.',
            'job'     => new JobListingResource($job),
        ], 201);
    }

    public function show(Company $company, int $jobId): JsonResponse
    {
        $job = JobListing::withoutGlobalScope(PublicJobScope::class)->findOrFail($jobId);

        if (! $this->memberOf($company)) {
            return response()->json(['message' => 'ليس لديك صلاحية للوصول إلى هذه الشركة.'], 403);
        }

        if (! $this->belongsTo($company, $job)) {
            return response()->json(['message' => 'هذه الوظيفة لا تنتمي إلى هذه الشركة.'], 403);
        }

        $job->load('skills');

        return response()->json(['job' => new JobListingResource($job)]);
    }

    public function update(UpdateJobListingRequest $request, Company $company, int $jobId): JsonResponse
    {
        $job = JobListing::withoutGlobalScope(PublicJobScope::class)->findOrFail($jobId);

        if (! $this->memberOf($company)) {
            return response()->json(['message' => 'ليس لديك صلاحية للوصول إلى هذه الشركة.'], 403);
        }

        if (! $this->belongsTo($company, $job)) {
            return response()->json(['message' => 'هذه الوظيفة لا تنتمي إلى هذه الشركة.'], 403);
        }

        $job->update($request->validated());
        $job->load('skills');

        return response()->json([
            'message' => 'تم تحديث الوظيفة بنجاح.',
            'job'     => new JobListingResource($job),
        ]);
    }

    public function destroy(Company $company, int $jobId): JsonResponse
    {
        $job = JobListing::withoutGlobalScope(PublicJobScope::class)->findOrFail($jobId);

        if (! $this->memberOf($company)) {
            return response()->json(['message' => 'ليس لديك صلاحية للوصول إلى هذه الشركة.'], 403);
        }

        if (! $this->belongsTo($company, $job)) {
            return response()->json(['message' => 'هذه الوظيفة لا تنتمي إلى هذه الشركة.'], 403);
        }

        $job->delete();

        return response()->json(['message' => 'تم حذف الوظيفة بنجاح.']);
    }

    public function publish(Company $company, int $jobId): JsonResponse
    {
        $job = JobListing::withoutGlobalScope(PublicJobScope::class)->findOrFail($jobId);

        if (! $this->memberOf($company)) {
            return response()->json(['message' => 'ليس لديك صلاحية للوصول إلى هذه الشركة.'], 403);
        }

        if (! $this->belongsTo($company, $job)) {
            return response()->json(['message' => 'هذه الوظيفة لا تنتمي إلى هذه الشركة.'], 403);
        }

        if ($job->status !== JobStatus::Draft) {
            return response()->json(['message' => 'يمكن نشر الوظائف في حالة المسودة فقط.'], 422);
        }

        if ($job->application_deadline && $job->application_deadline->isPast()) {
            return response()->json(['message' => 'لا يمكن نشر وظيفة انتهى تاريخ تقديمها.'], 422);
        }

        $job->status = JobStatus::Published;
        $job->published_at = now();
        $job->save();
        $job->load('skills');

        return response()->json([
            'message' => 'تم نشر الوظيفة بنجاح.',
            'job'     => new JobListingResource($job),
        ]);
    }

    public function close(Company $company, int $jobId): JsonResponse
    {
        $job = JobListing::withoutGlobalScope(PublicJobScope::class)->findOrFail($jobId);

        if (! $this->memberOf($company)) {
            return response()->json(['message' => 'ليس لديك صلاحية للوصول إلى هذه الشركة.'], 403);
        }

        if (! $this->belongsTo($company, $job)) {
            return response()->json(['message' => 'هذه الوظيفة لا تنتمي إلى هذه الشركة.'], 403);
        }

        if ($job->status !== JobStatus::Published) {
            return response()->json(['message' => 'يمكن إغلاق الوظائف المنشورة فقط.'], 422);
        }

        $job->status = JobStatus::Closed;
        $job->save();
        $job->load('skills');

        return response()->json([
            'message' => 'تم إغلاق الوظيفة بنجاح.',
            'job'     => new JobListingResource($job),
        ]);
    }

    public function syncSkills(SyncJobSkillsRequest $request, Company $company, int $jobId): JsonResponse
    {
        $job = JobListing::withoutGlobalScope(PublicJobScope::class)->findOrFail($jobId);

        if (! $this->memberOf($company)) {
            return response()->json(['message' => 'ليس لديك صلاحية للوصول إلى هذه الشركة.'], 403);
        }

        if (! $this->belongsTo($company, $job)) {
            return response()->json(['message' => 'هذه الوظيفة لا تنتمي إلى هذه الشركة.'], 403);
        }

        $job->skills()->sync($request->input('skills', []));
        JobCache::invalidate();
        $job->load('skills');

        return response()->json([
            'message' => 'تم تحديث مهارات الوظيفة بنجاح.',
            'job'     => new JobListingResource($job),
        ]);
    }
}
