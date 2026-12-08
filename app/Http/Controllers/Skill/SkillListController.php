<?php

namespace App\Http\Controllers\Skill;

use App\Http\Controllers\Controller;
use App\Http\Resources\SkillResource;
use App\Models\Skill;
use Illuminate\Http\JsonResponse;

class SkillListController extends Controller
{
    public function index(): JsonResponse
    {
        $skills = Skill::orderBy('name')->paginate(50);

        return response()->json(SkillResource::collection($skills)->response()->getData(true));
    }
}
