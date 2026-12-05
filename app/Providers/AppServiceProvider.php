<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // The website is the only API client; per-visitor limits live in the website and Nginx.
        RateLimiter::for('frontend-api', fn (Request $request): Limit => Limit::perMinute(60)->by('frontend'));
        RateLimiter::for('shop-api', fn (Request $request): Limit => Limit::perMinute(1000)->by('shop-frontend'));
    }
}
