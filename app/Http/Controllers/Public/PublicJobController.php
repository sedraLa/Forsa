<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Http\Requests\PublicJobFilterRequest;
use App\Http\Resources\JobListingResource;
use App\Models\JobListing;
use App\Services\JobCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;

class PublicJobController extends Controller
{
    public function index(PublicJobFilterRequest $request): JsonResponse
    {
        $params = array_filter($request->validated(), fn($v) => $v !== null);
        $key    = JobCache::listingKey($params);

        $data = Cache::remember($key, JobCache::TTL, function () use ($request) {
            $jobs = JobListing::with(['skills', 'company'])
                ->search($request->input('search'))
                ->forCity($request->input('city'))
                ->forEmploymentType($request->input('employment_type'))
                ->forSalaryMin($request->filled('salary_min') ? (int) $request->input('salary_min') : null)
                ->forSalaryMax($request->filled('salary_max') ? (int) $request->input('salary_max') : null)
                ->forSkills($request->input('skills'))
                ->latest('published_at')
                ->paginate(15);

            return JobListingResource::collection($jobs)->response()->getData(true);
        });

        return response()->json($data);
    }

    public function show(string $slug): JsonResponse
    {
        $key  = JobCache::detailKey($slug);

        $data = Cache::remember($key, JobCache::TTL, function () use ($slug) {
            $job = JobListing::with(['skills', 'company'])
                ->where('slug', $slug)
                ->firstOrFail();

            return ['job' => new JobListingResource($job)];
        });

        return response()->json($data);
    }
}
