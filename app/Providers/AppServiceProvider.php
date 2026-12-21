<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use App\Models\Inventory;
use App\Models\Sale;
use App\Observers\InventoryObserver;
use App\Observers\SaleObserver;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Inventory::observe(InventoryObserver::class);
        Sale::observe(SaleObserver::class);

        $this->configureRateLimiting();
    }

    /**
     * Named limiters used by routes/api.php.
     *
     * 'login' allows 5 attempts per minute for each email + IP pair.
     * That slows down password guessing on one account without locking
     * out the whole shop when several staff share one router.
     */
    protected function configureRateLimiting(): void
    {
        RateLimiter::for('login', function (Request $request) {
            return Limit::perMinute(5)->by(
                Str::lower((string) $request->input('email')) . '|' . $request->ip()
            );
        });
    }
}