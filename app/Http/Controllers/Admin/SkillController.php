<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreSkillRequest;
use App\Http\Requests\UpdateSkillRequest;
use App\Http\Resources\SkillResource;
use App\Models\Skill;
use Illuminate\Http\JsonResponse;

class SkillController extends Controller
{
    public function store(StoreSkillRequest $request): JsonResponse
    {
        $skill = Skill::create($request->validated());

        return response()->json([
            'message' => 'تم إنشاء المهارة بنجاح.',
            'skill'   => new SkillResource($skill),
        ], 201);
    }

    public function update(UpdateSkillRequest $request, Skill $skill): JsonResponse
    {
        $skill->update($request->validated());

        return response()->json([
            'message' => 'تم تحديث المهارة بنجاح.',
            'skill'   => new SkillResource($skill),
        ]);
    }

    public function destroy(Skill $skill): JsonResponse
    {
        if ($skill->candidates()->exists() || $skill->jobListings()->exists()) {
            return response()->json([
                'message' => 'لا يمكن حذف هذه المهارة لأنها مرتبطة بمرشحين أو وظائف.',
            ], 409);
        }

        $skill->delete();

        return response()->json([
            'message' => 'تم حذف المهارة بنجاح.',
        ]);
    }
}
