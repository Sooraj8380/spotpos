<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AnalyticsService;
use App\Support\ResolvesEventScope;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

class OrderAnalyticsController extends Controller
{
    use ResolvesEventScope;

    public function __construct(private readonly AnalyticsService $analytics)
    {
    }

    public function index(Request $request): View
    {
        $selectedEventId = $this->resolveScopedEventId($request);
        $events = $this->availableEventsForCurrentUser(false);

        $defaultStart = now()->subDays(13)->startOfDay();
        $defaultEnd = now()->endOfDay();

        $startDate = $this->parseDate($request->query('start_date'), $defaultStart)->startOfDay();
        $endDate = $this->parseDate($request->query('end_date'), $defaultEnd)->endOfDay();

        if ($startDate->gt($endDate)) {
            [$startDate, $endDate] = [$endDate->copy()->startOfDay(), $startDate->copy()->endOfDay()];
        }

        // Prevent CPU/memory exhaustion on huge arbitrary date spans.
        if ($startDate->diffInDays($endDate) > 366) {
            $startDate = $endDate->copy()->subDays(365)->startOfDay();
        }

        $report = $this->analytics->getOrderAnalytics($startDate, $endDate, $selectedEventId);

        return view('admin.analytics.orders', [
            'report' => $report,
            'startDate' => $startDate->toDateString(),
            'endDate' => $endDate->toDateString(),
            'events' => $events,
            'selectedEventId' => $selectedEventId,
            'isStallHandler' => $this->isStallHandler(),
        ]);
    }

    private function parseDate(mixed $input, Carbon $fallback): Carbon
    {
        if (! is_string($input) || trim($input) === '') {
            return $fallback->copy();
        }

        try {
            return Carbon::parse($input);
        } catch (Throwable) {
            return $fallback->copy();
        }
    }
}
