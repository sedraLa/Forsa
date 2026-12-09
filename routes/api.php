<?php

use App\Http\Controllers\Admin\SkillController as AdminSkillController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Candidate\ApplicationController;
use App\Http\Controllers\Candidate\CandidateProfileController;
use App\Http\Controllers\Candidate\CandidateSkillController;
use App\Http\Controllers\Candidate\CvController;
use App\Http\Controllers\Company\CompanyApplicationController;
use App\Http\Controllers\Company\CompanyController;
use App\Http\Controllers\Company\JobListingController;
use App\Http\Controllers\Public\PublicJobController;
use App\Http\Controllers\Skill\SkillListController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {

    Route::get('jobs', [PublicJobController::class, 'index'])->middleware('throttle:public-jobs');
    Route::get('jobs/{slug}', [PublicJobController::class, 'show'])->middleware('throttle:public-jobs');

    Route::prefix('auth')->group(function () {
        Route::post('register', [AuthController::class, 'register'])->middleware('throttle:register');
        Route::post('login', [AuthController::class, 'login'])->middleware('throttle:login');

        Route::middleware('auth:sanctum')->group(function () {
            Route::post('logout', [AuthController::class, 'logout']);
            Route::get('me', [AuthController::class, 'me']);
        });
    });

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('skills', [SkillListController::class, 'index']);
        Route::get('candidate/cv', [CvController::class, 'download']);
    });

    Route::middleware(['auth:sanctum', 'role:admin'])->prefix('admin')->group(function () {
        Route::post('skills', [AdminSkillController::class, 'store'])->middleware('throttle:admin');
        Route::put('skills/{skill}', [AdminSkillController::class, 'update'])->middleware('throttle:admin');
        Route::delete('skills/{skill}', [AdminSkillController::class, 'destroy'])->middleware('throttle:admin');
    });

    Route::middleware(['auth:sanctum', 'role:candidate'])->group(function () {
        Route::get('candidate/profile', [CandidateProfileController::class, 'show']);
        Route::put('candidate/profile', [CandidateProfileController::class, 'update']);
        Route::get('candidate/skills', [CandidateSkillController::class, 'index']);
        Route::post('candidate/skills', [CandidateSkillController::class, 'store']);
        Route::delete('candidate/skills/{skill}', [CandidateSkillController::class, 'destroy']);
        Route::get('candidate/applications', [ApplicationController::class, 'index']);
        Route::get('candidate/applications/{application}', [ApplicationController::class, 'show']);
        Route::patch('candidate/applications/{application}/withdraw', [ApplicationController::class, 'withdraw']);
        Route::post('candidate/cv', [CvController::class, 'upload']);
        Route::post('jobs/{slug}/applications', [ApplicationController::class, 'store'])
            ->middleware('throttle:applications');
    });

    Route::middleware(['auth:sanctum', 'role:company'])->group(function () {
        Route::post('companies', [CompanyController::class, 'store']);
        Route::get('companies', [CompanyController::class, 'index']);
        Route::get('companies/{company}', [CompanyController::class, 'show']);
        Route::put('companies/{company}', [CompanyController::class, 'update']);

        Route::prefix('companies/{company}/jobs')->group(function () {
            Route::get('', [JobListingController::class, 'index']);
            Route::post('', [JobListingController::class, 'store']);
            Route::get('{job}', [JobListingController::class, 'show']);
            Route::put('{job}', [JobListingController::class, 'update']);
            Route::delete('{job}', [JobListingController::class, 'destroy']);
            Route::patch('{job}/publish', [JobListingController::class, 'publish']);
            Route::patch('{job}/close', [JobListingController::class, 'close']);
            Route::put('{job}/skills', [JobListingController::class, 'syncSkills']);
            Route::get('{job}/applications', [CompanyApplicationController::class, 'index']);
            Route::get('{job}/applications/{application}', [CompanyApplicationController::class, 'show']);
            Route::patch('{job}/applications/{application}/status', [CompanyApplicationController::class, 'updateStatus']);
        });
    });

});
