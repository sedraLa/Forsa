<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Http\Requests\PublicJobFilterRequest;
use App\Http\Resources\JobListingResource;
use App\Models\JobListing;
use Illuminate\Http\JsonResponse;

class PublicJobController extends Controller
{
    public function index(PublicJobFilterRequest $request): JsonResponse
    {
        $jobs = JobListing::with(['skills', 'company'])
            ->search($request->input('search'))
            ->forCity($request->input('city'))
            ->forEmploymentType($request->input('employment_type'))
            ->forSalaryMin($request->filled('salary_min') ? (int) $request->input('salary_min') : null)
            ->forSalaryMax($request->filled('salary_max') ? (int) $request->input('salary_max') : null)
            ->forSkills($request->input('skills'))
            ->latest('published_at')
            ->paginate(15);

        return response()->json(JobListingResource::collection($jobs)->response()->getData(true));
    }

    public function show(string $slug): JsonResponse
    {
        $job = JobListing::with(['skills', 'company'])
            ->where('slug', $slug)
            ->firstOrFail();

        return response()->json(['job' => new JobListingResource($job)]);
    }
}
