<?php

namespace App\Http\Controllers\Company;

use App\Enums\CompanyMembershipRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCompanyRequest;
use App\Http\Requests\UpdateCompanyRequest;
use App\Http\Resources\CompanyResource;
use App\Models\Company;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

class CompanyController extends Controller
{
    public function store(StoreCompanyRequest $request): JsonResponse
    {
        $company = Company::create($request->validated());

        $company->users()->attach(Auth::id(), [
            'membership_role' => CompanyMembershipRole::Owner->value,
        ]);

        $company->refresh();

        return response()->json([
            'message' => 'تم إنشاء الشركة بنجاح.',
            'company' => new CompanyResource($company),
        ], 201);
    }

    public function index(): JsonResponse
    {
        $companies = Auth::user()->companies;

        return response()->json([
            'companies' => CompanyResource::collection($companies),
        ]);
    }

    public function show(Company $company): JsonResponse
    {
        if (! Auth::user()->companies->contains($company)) {
            return response()->json([
                'message' => 'ليس لديك صلاحية للوصول إلى هذه الشركة.',
            ], 403);
        }

        return response()->json([
            'company' => new CompanyResource($company),
        ]);
    }

    public function update(UpdateCompanyRequest $request, Company $company): JsonResponse
    {
        if (! Auth::user()->companies->contains($company)) {
            return response()->json([
                'message' => 'ليس لديك صلاحية للوصول إلى هذه الشركة.',
            ], 403);
        }

        $company->update($request->validated());

        return response()->json([
            'message' => 'تم تحديث بيانات الشركة بنجاح.',
            'company' => new CompanyResource($company),
        ]);
    }
}
