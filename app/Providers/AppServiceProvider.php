<?php

namespace App\Providers;

use App\Models\Event;
use App\Services\SettingService;
use App\Services\ThermalPrinterService;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Auth;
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

            $stallAutoPrintConfig = null;
            try {
                $user = Auth::user();
                if ($user && method_exists($user, 'isStallHandler') && $user->isStallHandler()) {
                    $accessibleIds = $user->accessibleEventIds(false);
                    $activeIds = $user->accessibleEventIds(true);
                    $sessionEventId = (int) session('active_stall_event_id', 0);
                    $scopedEventId = ($sessionEventId > 0 && in_array($sessionEventId, $activeIds, true))
                        ? $sessionEventId
                        : ($activeIds[0] ?? (($sessionEventId > 0 && in_array($sessionEventId, $accessibleIds, true)) ? $sessionEventId : ($accessibleIds[0] ?? null)));

                    if ($scopedEventId) {
                        $event = Event::query()->find($scopedEventId);
                        if ($event) {
                            $printerService = app(ThermalPrinterService::class);
                            $printerConfig = $printerService->resolvePrinterConfigForEvent($event);
                            if ($printerService->isBrowserAutoPrintDriver($printerConfig['driver']) && $printerConfig['auto_print']) {
                                $stallAutoPrintConfig = [
                                    'event_id' => $event->id,
                                    'event_name' => $event->name,
                                    'event_code' => $event->code,
                                    'printer_name' => $printerConfig['printer_name'] !== '' ? $printerConfig['printer_name'] : ($event->name . ' Counter'),
                                    'paper_width' => (int) ($printerConfig['paper_width'] ?: 80),
                                    'queue_url' => route('admin.stall.print-queue', ['event_id' => $event->id]),
                                    'auto_print' => true,
                                ];
                            }
                        }
                    }
                }
            } catch (Throwable) {
                $stallAutoPrintConfig = null;
            }

            $view->with('stallAutoPrintConfig', $stallAutoPrintConfig);
        });
    }
}
