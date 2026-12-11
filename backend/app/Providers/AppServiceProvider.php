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
        RateLimiter::for('orders', fn (Request $r) => [
            Limit::perMinute(5)->by('orders-m:'.$r->ip()),
            Limit::perDay(40)->by('orders-d:'.$r->ip()),
        ]);
        RateLimiter::for('uploads', fn (Request $r) => [
            Limit::perMinute(10)->by('uploads-m:'.$r->ip()),
            Limit::perDay((int) config('florea.uploads.per_ip_per_day'))->by('uploads-d:'.$r->ip()),
            Limit::perDay((int) config('florea.uploads.global_per_day'))->by('uploads-global'),
        ]);
        RateLimiter::for('track', fn (Request $r) => Limit::perMinute(10)->by('track:'.$r->ip()));
    }
}
