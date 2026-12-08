<?php

namespace App\Http\Controllers\Candidate;

use App\Http\Controllers\Controller;
use App\Http\Resources\SkillResource;
use App\Models\Skill;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CandidateSkillController extends Controller
{
    private function profile()
    {
        return Auth::user()->candidateProfile()
            ->firstOrCreate(['user_id' => Auth::id()]);
    }

    public function index(): JsonResponse
    {
        $skills = $this->profile()->skills;

        return response()->json([
            'skills' => SkillResource::collection($skills),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'skill_id' => ['required', 'integer', 'exists:skills,id'],
        ], [
            'skill_id.required' => 'معرّف المهارة مطلوب.',
            'skill_id.exists'   => 'المهارة المحددة غير موجودة.',
        ]);

        $profile = $this->profile();

        try {
            $profile->skills()->attach($request->skill_id);
        } catch (UniqueConstraintViolationException) {
            return response()->json([
                'message' => 'هذه المهارة مضافة بالفعل إلى ملفك الشخصي.',
            ], 409);
        }

        return response()->json([
            'message' => 'تم إضافة المهارة بنجاح.',
            'skills'  => SkillResource::collection($profile->skills()->get()),
        ], 201);
    }

    public function destroy(Skill $skill): JsonResponse
    {
        $profile = $this->profile();

        if (! $profile->skills()->where('skill_id', $skill->id)->exists()) {
            return response()->json([
                'message' => 'هذه المهارة غير مرتبطة بملفك الشخصي.',
            ], 404);
        }

        $profile->skills()->detach($skill->id);

        return response()->json([
            'message' => 'تم إزالة المهارة بنجاح.',
        ]);
    }
}
