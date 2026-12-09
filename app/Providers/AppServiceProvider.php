<?php

namespace App\Providers;

use App\Contracts\FileScannerInterface;
use App\Models\JobListing;
use App\Observers\JobListingObserver;
use App\Services\PdfFileScanner;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(FileScannerInterface::class, PdfFileScanner::class);
    }

    public function boot(): void
    {
        JobListing::observe(JobListingObserver::class);

        RateLimiter::for('login', function (Request $request) {
            return Limit::perMinute(5)
                ->by($request->ip() . '|' . strtolower((string) $request->input('email', '')))
                ->response(fn() => response()->json(['message' => 'عدد كبير من المحاولات. يرجى المحاولة لاحقاً.'], 429));
        });

        RateLimiter::for('register', function (Request $request) {
            return Limit::perMinute(10)
                ->by($request->ip())
                ->response(fn() => response()->json(['message' => 'عدد كبير من طلبات التسجيل. يرجى المحاولة لاحقاً.'], 429));
        });

        RateLimiter::for('public-jobs', function (Request $request) {
            return Limit::perMinute(60)
                ->by($request->ip())
                ->response(fn() => response()->json(['message' => 'عدد كبير من الطلبات. يرجى المحاولة لاحقاً.'], 429));
        });

        RateLimiter::for('admin', function (Request $request) {
            return Limit::perMinute(30)
                ->by($request->user()?->id ?? $request->ip())
                ->response(fn() => response()->json(['message' => 'عدد كبير من الطلبات الإدارية. يرجى المحاولة لاحقاً.'], 429));
        });

        RateLimiter::for('applications', function (Request $request) {
            return Limit::perMinute(10)
                ->by($request->user()?->id ?? $request->ip())
                ->response(fn() => response()->json(['message' => 'عدد كبير من طلبات التقديم. يرجى المحاولة لاحقاً.'], 429));
        });
    }
}
