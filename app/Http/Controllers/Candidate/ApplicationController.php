<?php

namespace App\Http\Controllers\Candidate;

use App\Exceptions\DuplicateApplicationException;
use App\Exceptions\InvalidStatusTransitionException;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreApplicationRequest;
use App\Http\Resources\ApplicationResource;
use App\Models\Application;
use App\Models\JobListing;
use App\Services\ApplicationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

class ApplicationController extends Controller
{
    public function __construct(private ApplicationService $service) {}

    public function store(StoreApplicationRequest $request, string $slug): JsonResponse
    {
        $job = JobListing::with(['skills', 'company'])
            ->where('slug', $slug)
            ->firstOrFail();

        $user    = Auth::user();
        $profile = $user->candidateProfile;

        if (! $profile) {
            return response()->json([
                'message' => 'يجب إنشاء ملفك الشخصي قبل التقديم على وظيفة.',
            ], 422);
        }

        try {
            $application = $this->service->apply($profile, $job, $request->input('cover_letter'));
        } catch (DuplicateApplicationException $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        }

        $application->load('jobListing.company', 'jobListing.skills');

        return response()->json([
            'message'     => 'تم تقديم طلبك بنجاح.',
            'application' => new ApplicationResource($application),
        ], 201);
    }

    public function index(): JsonResponse
    {
        $profile = Auth::user()->candidateProfile;

        if (! $profile) {
            return response()->json(['applications' => [], 'meta' => []], 200);
        }

        $applications = $profile->applications()
            ->with(['jobListing.company', 'jobListing.skills'])
            ->latest()
            ->paginate(15);

        return response()->json(
            ApplicationResource::collection($applications)->response()->getData(true)
        );
    }

    public function show(Application $application): JsonResponse
    {
        $profile = Auth::user()->candidateProfile;

        if (! $profile || $application->candidate_profile_id !== $profile->id) {
            return response()->json([
                'message' => 'لا يمكنك الوصول إلى هذا الطلب.',
            ], 403);
        }

        $application->load('jobListing.company', 'jobListing.skills');

        return response()->json([
            'application' => new ApplicationResource($application),
        ]);
    }

    public function withdraw(Application $application): JsonResponse
    {
        $profile = Auth::user()->candidateProfile;

        if (! $profile || $application->candidate_profile_id !== $profile->id) {
            return response()->json([
                'message' => 'لا يمكنك الوصول إلى هذا الطلب.',
            ], 403);
        }

        try {
            $application = $this->service->withdraw($application, Auth::user());
        } catch (InvalidStatusTransitionException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $application->load('jobListing.company', 'jobListing.skills');

        return response()->json([
            'message'     => 'تم سحب طلبك بنجاح.',
            'application' => new ApplicationResource($application),
        ]);
    }
}
