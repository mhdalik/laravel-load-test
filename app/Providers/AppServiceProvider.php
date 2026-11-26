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
        RateLimiter::for('booking-write', fn (Request $request) => Limit::perMinute(30)->by($request->ip()));
        RateLimiter::for('catalog-read', fn (Request $request) => Limit::perMinute(300)->by($request->ip()));
        // The bundled k6 baseline sends one checkout per second from one IP.
        RateLimiter::for('checkout', fn (Request $request) => Limit::perMinute(120)->by($request->ip()));
        RateLimiter::for('payment-webhook', fn (Request $request) => Limit::perMinute(120)->by($request->ip()));
        RateLimiter::for('crm-import', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));
        RateLimiter::for('erp-write', fn (Request $request) => Limit::perMinute(20)->by($request->ip()));
    }
}
