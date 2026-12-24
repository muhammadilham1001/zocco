<?php

namespace App\Providers;

use App\Services\MidtransService;
use App\Services\RajaOngkirService;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(RajaOngkirService::class, function () {
            return new RajaOngkirService();
        });

        $this->app->singleton(MidtransService::class, function () {
            return new MidtransService();
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
