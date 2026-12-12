<?php

namespace App\Providers;

use App\Models\Category;
use App\Models\Product;
use App\Models\Setting;
use App\Services\StorePages;
use App\Support\IndexNow;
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

        $this->rebuildStorePagesAfterCatalogChanges();
    }

    /** One rebuild per request, after the response is sent: the admin never waits for it and a failure is only logged. */
    private function rebuildStorePagesAfterCatalogChanges(): void
    {
        if (! config('florea.live_pages')) {
            return;
        }
        $queued = false;
        $queue = function () use (&$queued) {
            if ($queued || $this->app->runningInConsole() && ! $this->app->runningUnitTests()) {
                return;
            }
            $queued = true;
            $this->app->terminating(function () use (&$queued) {
                if (! $queued) {
                    return;
                }
                $queued = false;
                rescue(fn () => IndexNow::submit($this->app->make(StorePages::class)->build(config('florea.store_dir'))['changed']));
            });
        };
        foreach ([Product::class, Category::class, Setting::class] as $model) {
            $model::saved($queue);
            $model::deleted($queue);
        }
    }
}
