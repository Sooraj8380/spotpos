<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Services\AnalyticsService;
use App\Support\ResolvesEventScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    use ResolvesEventScope;

    public function __construct(private readonly AnalyticsService $analytics)
    {
    }

    public function index(Request $request): View|RedirectResponse
    {
        if ($this->isStallHandler()) {
            return redirect()->route('admin.stall.counter');
        }
        $selectedEventId = $this->resolveScopedEventId($request);
        $dashboard = $this->analytics->getDashboardData($selectedEventId);
        $events = $this->availableEventsForCurrentUser(false);
        $selectedEvent = $selectedEventId ? $events->firstWhere('id', $selectedEventId) : null;
        $eventBreakdown = (! $this->isStallHandler() && $selectedEventId === null)
            ? $this->analytics->getEventBreakdown()
            : collect();

        return view('admin.dashboard.index', [
            'dashboard' => $dashboard,
            'events' => $events,
            'selectedEventId' => $selectedEventId,
            'selectedEvent' => $selectedEvent,
            'eventBreakdown' => $eventBreakdown,
            'isStallHandler' => $this->isStallHandler(),
        ]);
    }
}
