<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AnalyticsService;
use App\Support\ResolvesEventScope;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OrderAnalyticsController extends Controller
{
    use ResolvesEventScope;

    public function __construct(private readonly AnalyticsService $analytics)
    {
    }

    public function index(Request $request): View
    {
        $selectedEventId = $this->resolveScopedEventId($request);
        $events = $this->filterEventsForCurrentUser($request);

        [$startDate, $endDate] = $this->analytics->resolveDateRange(
            $request->query('start_date'),
            $request->query('end_date'),
            now()->subDays(13)->startOfDay(),
            now()->endOfDay()
        );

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
}
