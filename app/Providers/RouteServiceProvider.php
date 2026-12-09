<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * The path to the "home" route for your application.
     *
     * Typically, users are redirected here after authentication.
     *
     * @var string
     */
    public const HOME = '/admin/dashboard';

    /**
     * Define your route model bindings, pattern filters, and other route configuration.
     */
    public function boot(): void
    {
        $this->configureRateLimiting();

        $this->routes(function () {
            Route::middleware('api')
                ->prefix('api')
                ->group(base_path('routes/api.php'));

            Route::middleware('web')
                ->group(base_path('routes/web.php'));
        });
    }

    /**
     * Configure the rate limiters for the application.
     */
    protected function configureRateLimiting(): void
    {
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('qr-orders', function (Request $request) {
            $mobile = preg_replace('/\D+/', '', (string) $request->input('customer_mobile', '')) ?? '';

            return [
                Limit::perMinute(10)->by($request->ip() . '|' . $mobile),
                Limit::perMinute(120)->by($request->ip()),
            ];
        });

        RateLimiter::for('order-status', function (Request $request) {
            $orderNumber = (string) $request->route('orderNumber', '');

            return [
                Limit::perMinute(30)->by($request->ip() . '|' . $orderNumber),
                Limit::perMinute(180)->by($request->ip()),
            ];
        });

        RateLimiter::for('payment-verify', function (Request $request) {
            $rzpOrderId = (string) $request->input('razorpay_order_id', '');

            return [
                Limit::perMinute(10)->by($request->ip() . '|' . $rzpOrderId),
                Limit::perMinute(120)->by($request->ip()),
            ];
        });
    }
}
