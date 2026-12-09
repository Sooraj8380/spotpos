<?php

namespace App\Providers;

use App\Services\SettingService;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Throwable;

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
        Paginator::useBootstrapFive();

        View::composer('admin.*', function ($view): void {
            try {
                $settings = app(SettingService::class);
                $view->with('appShopName', $settings->get('shop_name', 'SpotPOS Admin'));
                $view->with('currencySymbol', $settings->get('currency_symbol', '₹'));
            } catch (Throwable) {
                $view->with('appShopName', 'SpotPOS Admin');
                $view->with('currencySymbol', '₹');
            }
        });
    }
}
