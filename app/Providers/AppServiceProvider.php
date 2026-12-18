<?php

namespace App\Providers;

use App\Models\Assessment;
use App\Observers\AssessmentObserver;
use App\Services\ScoringService;
use App\Support\AppSettings;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(ScoringService::class, function () {
            return new ScoringService(
                maxLevel: 4,
                capableThreshold: AppSettings::capableThreshold(),
            );
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Paksa HTTPS di production (Railway berada di belakang proxy HTTPS)
        if (config('app.env') === 'production') {
            URL::forceScheme('https');
        }

        Assessment::observe(AssessmentObserver::class);

        // PRD §11: Rate limiting login (max 5 per minute)
        RateLimiter::for('login', function (Request $request) {
            $email = (string) $request->email;

            return Limit::perMinute(5)->by($email.$request->ip());
        });

        // PRD §11: API rate limiting (60 per minute)
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });
    }
}