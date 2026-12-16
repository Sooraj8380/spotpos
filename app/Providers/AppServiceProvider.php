<?php

namespace App\Providers;

use App\Models\Event;
use App\Services\SettingService;
use App\Services\ThermalPrinterService;
use App\Support\PublicMedia;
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

                $shopLogoUrl = PublicMedia::url($settings->get('shop_logo'));
                if ($shopLogoUrl === null) {
                    foreach (['Crocodile_Mascot_Badge_Logo.png', 'Crocodile Mascot Badge Logo.png'] as $logoFile) {
                        $shopLogoUrl = $this->resolvePublicImageUrl($logoFile);
                        if ($shopLogoUrl !== null) {
                            break;
                        }
                    }
                }
                $view->with('appShopLogoUrl', $shopLogoUrl);
            } catch (Throwable) {
                $view->with('appShopName', 'SpotPOS Admin');
                $view->with('currencySymbol', '₹');
                $view->with('appShopLogoUrl', null);
            }

            $view->with('appFaviconUrl', $this->resolvePublicImageUrl('crocodile_favicon.png', true));

            $stallAutoPrintConfig = null;
            $activeStallEvent = null;
            $handlerAssignedEvents = collect();
            try {
                $user = Auth::user();
                if ($user && method_exists($user, 'isStallHandler') && $user->isStallHandler()) {
                    $handlerAssignedEvents = $user->events()
                        ->wherePivot('is_active', true)
                        ->orderByDesc('events.is_active')
                        ->orderBy('events.name')
                        ->get(['events.id', 'events.name', 'events.code', 'events.place', 'events.is_active']);

                    $accessibleIds = $handlerAssignedEvents->pluck('id')->map(fn ($id): int => (int) $id)->all();
                    $firstActiveId = $handlerAssignedEvents->firstWhere('is_active', true)?->id;
                    $sessionEventId = (int) session('active_stall_event_id', 0);

                    $scopedEventId = ($sessionEventId > 0 && in_array($sessionEventId, $accessibleIds, true))
                        ? $sessionEventId
                        : ($firstActiveId ? (int) $firstActiveId : ($accessibleIds[0] ?? null));

                    if ($scopedEventId) {
                        $activeStallEvent = $handlerAssignedEvents->firstWhere('id', $scopedEventId)
                            ?? Event::query()->find($scopedEventId);
                        $printerEvent = Event::query()->find($scopedEventId);

                        if ($printerEvent) {
                            $printerService = app(ThermalPrinterService::class);
                            $printerConfig = $printerService->resolvePrinterConfigForEvent($printerEvent);
                            if ($printerService->shouldUseBrowserAutoPrint($printerEvent, $printerConfig)) {
                                $stallAutoPrintConfig = [
                                    'event_id' => $printerEvent->id,
                                    'event_name' => $printerEvent->name,
                                    'event_code' => $printerEvent->code,
                                    'mode' => $printerConfig['configured_driver'] ?? $printerConfig['driver'],
                                    'printer_name' => $printerConfig['printer_name'] !== '' ? $printerConfig['printer_name'] : ($printerEvent->name . ' Counter'),
                                    'paper_width' => (int) ($printerConfig['paper_width'] ?: 80),
                                    'queue_url' => route('admin.stall.print-queue', ['event_id' => $printerEvent->id]),
                                    'auto_print' => true,
                                ];
                            }
                        }
                    }
                }
            } catch (Throwable) {
                $stallAutoPrintConfig = null;
                $activeStallEvent = null;
                $handlerAssignedEvents = collect();
            }

            $view->with('stallAutoPrintConfig', $stallAutoPrintConfig);
            $view->with('activeStallEvent', $activeStallEvent);
            $view->with('handlerAssignedEvents', $handlerAssignedEvents);
        });
    }

    /**
     * Resolve a file inside public/img to a request-base-aware URL.
     */
    private function resolvePublicImageUrl(string $fileName, bool $versioned = false): ?string
    {
        $fullPath = public_path('img/' . $fileName);
        if (! is_file($fullPath)) {
            return null;
        }

        $encodedName = rawurlencode($fileName);
        $url = (! app()->runningInConsole() && request())
            ? rtrim(request()->getBaseUrl(), '/') . '/img/' . $encodedName
            : asset('img/' . $encodedName);

        if ($versioned) {
            $mtime = @filemtime($fullPath);
            if ($mtime !== false) {
                $url .= '?v=' . $mtime;
            }
        }

        return $url;
    }
}
