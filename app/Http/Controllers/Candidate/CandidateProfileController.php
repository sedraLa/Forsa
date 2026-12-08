<?php

namespace App\Http\Controllers\Candidate;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateCandidateProfileRequest;
use App\Http\Resources\CandidateProfileResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

class CandidateProfileController extends Controller
{
    public function show(): JsonResponse
    {
        $profile = Auth::user()->candidateProfile()
            ->firstOrCreate(['user_id' => Auth::id()]);

        return response()->json([
            'profile' => new CandidateProfileResource($profile),
        ]);
    }

    public function update(UpdateCandidateProfileRequest $request): JsonResponse
    {
        $profile = Auth::user()->candidateProfile()
            ->firstOrCreate(['user_id' => Auth::id()]);

        $profile->update($request->only(['phone', 'city', 'bio']));

        return response()->json([
            'message' => 'تم تحديث الملف الشخصي بنجاح.',
            'profile' => new CandidateProfileResource($profile),
        ]);
    }
}
