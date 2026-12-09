<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Payment;
use App\Services\AnalyticsService;
use App\Services\ExcelExportService;
use App\Support\ResolvesEventScope;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class SalesAnalyticsController extends Controller
{
    use ResolvesEventScope;

    public function __construct(
        private readonly AnalyticsService $analytics,
        private readonly ExcelExportService $exporter
    ) {
    }

    public function index(Request $request): View
    {
        [$startDate, $endDate, $paymentStatus, $selectedEventId] = $this->parseFilters($request);
        $report = $this->analytics->getSalesAnalytics($startDate, $endDate, $paymentStatus, $selectedEventId);
        $events = $this->availableEventsForCurrentUser(false);

        return view('admin.analytics.sales', [
            'report' => $report,
            'startDate' => $startDate->toDateString(),
            'endDate' => $endDate->toDateString(),
            'paymentStatus' => $paymentStatus,
            'events' => $events,
            'selectedEventId' => $selectedEventId,
            'isStallHandler' => $this->isStallHandler(),
        ]);
    }

    public function export(Request $request)
    {
        [$startDate, $endDate, $paymentStatus, $selectedEventId] = $this->parseFilters($request);
        $format = strtolower((string) $request->query('format', 'csv'));

        $report = $this->analytics->getSalesAnalytics($startDate, $endDate, $paymentStatus, $selectedEventId);
        $headers = [
            'Event Name',
            'City / Place',
            'Order Number',
            'Token Number',
            'Customer Name',
            'Customer Mobile',
            'Subtotal',
            'Discount',
            'GST',
            'Gross Amount',
            'Refunded Amount',
            'Net Revenue',
            'Payment Method',
            'Payment Status',
            'Razorpay Payment ID',
            'Payment Date',
        ];

        $rows = $report['sales_rows']->map(function (Payment $p): array {
            return [
                $p->order->event->name ?? 'General',
                $p->order->event->place ?? '—',
                $p->order->order_number ?? '',
                $p->order->token_number ?? '',
                $p->order->customer_name ?? '',
                $p->order->customer_mobile ?? '',
                round((float) ($p->order->subtotal ?? 0), 2),
                round((float) ($p->order->discount_amount ?? 0), 2),
                round((float) ($p->order->gst_amount ?? 0), 2),
                round((float) $p->amount, 2),
                round((float) $p->refunded_amount, 2),
                round($p->netAmount(), 2),
                strtoupper((string) ($p->payment_method ?? '')),
                strtoupper($p->status),
                $p->razorpay_payment_id ?? '',
                optional($p->payment_date ?? $p->created_at)->format('Y-m-d H:i:s'),
            ];
        });

        $eventPrefix = '';
        if ($selectedEventId) {
            $event = Event::query()->find($selectedEventId);
            if ($event) {
                $eventPrefix = Str::slug($event->name) . '-';
            }
        }

        $fileBase = 'sales-report-' . $eventPrefix . $startDate->format('Ymd') . '-to-' . $endDate->format('Ymd');

        if ($format === 'xlsx' || $format === 'excel') {
            return $this->exporter->downloadXlsx($fileBase . '.xlsx', $headers, $rows);
        }

        return $this->exporter->streamCsv($fileBase . '.csv', $headers, $rows);
    }

    private function parseFilters(Request $request): array
    {
        $selectedEventId = $this->resolveScopedEventId($request);
        $defaultStart = now()->subDays(29)->startOfDay();
        $defaultEnd = now()->endOfDay();

        $startDate = $this->parseDate($request->query('start_date'), $defaultStart)->startOfDay();
        $endDate = $this->parseDate($request->query('end_date'), $defaultEnd)->endOfDay();

        if ($startDate->gt($endDate)) {
            [$startDate, $endDate] = [$endDate->copy()->startOfDay(), $startDate->copy()->endOfDay()];
        }

        if ($startDate->diffInDays($endDate) > 366) {
            $startDate = $endDate->copy()->subDays(365)->startOfDay();
        }

        $rawStatus = (string) $request->query('payment_status', 'all');
        $paymentStatus = ($rawStatus === 'all' || array_key_exists($rawStatus, Payment::STATUSES))
            ? $rawStatus
            : 'all';

        return [$startDate, $endDate, $paymentStatus, $selectedEventId];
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
