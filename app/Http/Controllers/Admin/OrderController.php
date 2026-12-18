<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PrinterJob;
use App\Models\Token;
use App\Services\ExcelExportService;
use App\Services\Msg91WhatsAppService;
use App\Services\PdfExportService;
use App\Services\SettingService;
use App\Services\ThermalPrinterService;
use App\Support\ResolvesEventScope;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class OrderController extends Controller
{
    use ResolvesEventScope;

    public function __construct(
        private readonly ThermalPrinterService $printerService,
        private readonly SettingService $settings,
        private readonly ExcelExportService $excelExporter,
        private readonly PdfExportService $pdfExporter,
        private readonly Msg91WhatsAppService $whatsAppService
    ) {
    }

    public function index(Request $request): View
    {
        [$query, $filters] = $this->buildFilteredOrdersQuery($request);

        $orders = $query
            ->with(['token', 'latestPayment', 'event'])
            ->latest('ordered_at')
            ->paginate(15)
            ->withQueryString();

        $events = $this->filterEventsForCurrentUser($request);
        $isStallHandler = $this->isStallHandler();

        return view('admin.orders.index', array_merge($filters, [
            'orders' => $orders,
            'events' => $events,
            'isStallHandler' => $isStallHandler,
        ]));
    }

    public function export(Request $request)
    {
        $format = strtolower((string) $request->query('format', 'xlsx'));
        [$query, $filters] = $this->buildFilteredOrdersQuery($request);

        $orders = $query
            ->with(['items', 'token', 'latestPayment', 'event'])
            ->latest('ordered_at')
            ->get();

        $shopName = (string) $this->settings->get('shop_name', 'SpotPOS Admin');
        $eventHeading = $this->formatEventHeading($filters['eventId']);
        $dateRangeLabel = $this->formatDateRangeLabel($filters['dateFrom'], $filters['dateTo']);
        $filterSummary = $this->formatExtraFilters($filters);
        $generatedAt = now()->format('d M Y, h:i A');

        $headers = [
            '#',
            'Order ID',
            'Event / City',
            'Token',
            'Customer',
            'Mobile',
            'Ordered Items',
            'Qty',
            'Subtotal',
            'GST',
            'Discount',
            'Total',
            'Payment',
            'Order Date',
        ];

        $totalQty = 0;
        $totalSubtotal = 0.0;
        $totalGst = 0.0;
        $totalDiscount = 0.0;
        $grandTotal = 0.0;

        $excelRows = [];
        $pdfRows = [];
        $itemDetailRows = [];
        $itemSerial = 1;

        foreach ($orders as $idx => $order) {
            $eventText = $order->event
                ? ($order->event->name . ' (' . $order->event->place . ')')
                : 'General';
            $tokenText = $order->token_number ?: '—';
            $qty = (int) $order->total_products;
            $subtotal = round((float) $order->subtotal, 2);
            $gst = round((float) $order->gst_amount, 2);
            $discount = round((float) $order->discount_amount, 2);
            $total = round((float) $order->total_amount, 2);

            $totalQty += $qty;
            $totalSubtotal += $subtotal;
            $totalGst += $gst;
            $totalDiscount += $discount;
            $grandTotal += $total;

            $payStatus = $order->paymentStatusLabel();
            $payMethod = strtoupper((string) ($order->latestPayment?->payment_method ?? ''));
            $paymentText = $payMethod !== '' ? "{$payStatus} ({$payMethod})" : $payStatus;

            $itemsSummary = $order->items
                ->map(fn ($item) => $item->product_name . ' x' . $item->quantity)
                ->implode("\n");
            if ($itemsSummary === '') {
                $itemsSummary = $qty . ' item(s)';
            }

            $orderDateText = $order->ordered_at?->format('d M Y, h:i A') ?? '';

            $excelRows[] = [
                $idx + 1,
                $order->order_number,
                $eventText,
                $tokenText,
                $order->customer_name,
                $order->customer_mobile,
                $itemsSummary,
                $qty,
                $subtotal,
                $gst,
                $discount,
                $total,
                $paymentText,
                $orderDateText,
            ];

            $pdfRows[] = [
                (string) ($idx + 1),
                $order->order_number,
                $eventText,
                $tokenText === '—' ? '-' : $tokenText,
                $order->customer_name,
                $order->customer_mobile,
                $itemsSummary,
                (string) $qty,
                number_format($subtotal, 2),
                number_format($gst, 2),
                number_format($discount, 2),
                number_format($total, 2),
                $paymentText,
                $orderDateText,
            ];

            foreach ($order->items as $item) {
                $itemDetailRows[] = [
                    $itemSerial++,
                    $order->order_number,
                    $eventText,
                    $tokenText,
                    $order->customer_name,
                    $order->customer_mobile,
                    $item->product_name,
                    round((float) $item->unit_price, 2),
                    (int) $item->quantity,
                    round((float) $item->discount_percentage, 1),
                    round((float) $item->discount_amount, 2),
                    round((float) $item->gst_percentage, 1),
                    round((float) $item->gst_amount, 2),
                    round((float) $item->line_total, 2),
                    $payMethod !== '' ? $payMethod : '—',
                    $order->latestPayment?->razorpay_order_id ?? '—',
                    $order->latestPayment?->razorpay_payment_id ?? '—',
                    $payStatus,
                    $orderDateText,
                    $order->notes ?? '—',
                ];
            }
        }

        $fileBase = $this->buildExportFilename($filters['eventId'], $filters['dateFrom'], $filters['dateTo']);

        if ($format === 'pdf') {
            $pdfColumns = [
                ['label' => '#', 'width' => 22, 'align' => 'C'],
                ['label' => 'Order ID', 'width' => 76, 'align' => 'L'],
                ['label' => 'Event / City', 'width' => 72, 'align' => 'L'],
                ['label' => 'Token', 'width' => 42, 'align' => 'C'],
                ['label' => 'Customer', 'width' => 56, 'align' => 'L'],
                ['label' => 'Mobile', 'width' => 52, 'align' => 'L'],
                ['label' => 'Ordered Items', 'width' => 112, 'align' => 'L'],
                ['label' => 'Qty', 'width' => 24, 'align' => 'R'],
                ['label' => 'Subtotal', 'width' => 46, 'align' => 'R'],
                ['label' => 'GST', 'width' => 40, 'align' => 'R'],
                ['label' => 'Discount', 'width' => 44, 'align' => 'R'],
                ['label' => 'Total', 'width' => 50, 'align' => 'R'],
                ['label' => 'Payment', 'width' => 86, 'align' => 'L'],
                ['label' => 'Order Date', 'width' => 80, 'align' => 'L'],
            ];

            $pdfTotals = $orders->isNotEmpty() ? [
                '',
                'TOTAL (' . $orders->count() . ')',
                '',
                '',
                '',
                '',
                '',
                (string) $totalQty,
                number_format($totalSubtotal, 2),
                number_format($totalGst, 2),
                number_format($totalDiscount, 2),
                number_format($grandTotal, 2),
                '',
                '',
            ] : null;

            return $this->pdfExporter->downloadTableReport($fileBase . '.pdf', [
                'title' => $shopName . ' - Orders Report',
                'event_heading' => $eventHeading,
                'date_range' => 'Date Range: ' . $dateRangeLabel,
                'filter_summary' => $filterSummary,
                'generated_at' => $generatedAt,
                'summary_items' => [
                    ['label' => 'TOTAL ORDERS', 'value' => number_format($orders->count())],
                    ['label' => 'TOTAL ITEMS', 'value' => number_format($totalQty)],
                    ['label' => 'SUBTOTAL', 'value' => 'Rs. ' . number_format($totalSubtotal, 2)],
                    ['label' => 'TOTAL GST', 'value' => 'Rs. ' . number_format($totalGst, 2)],
                    ['label' => 'TOTAL DISCOUNT', 'value' => 'Rs. ' . number_format($totalDiscount, 2)],
                    ['label' => 'GRAND TOTAL', 'value' => 'Rs. ' . number_format($grandTotal, 2)],
                ],
                'columns' => $pdfColumns,
                'rows' => $pdfRows,
                'totals_row' => $pdfTotals,
                'empty_message' => 'No orders found for the selected filters.',
            ]);
        }

        // Exact consistent column widths matching all 14 columns on Sheet 1
        $excelColWidths = [6, 20, 26, 12, 18, 15, 34, 8, 13, 12, 12, 14, 24, 21];

        $excelTotals = $orders->isNotEmpty() ? [
            '',
            'TOTAL (' . $orders->count() . ' orders)',
            '',
            '',
            '',
            '',
            '',
            $totalQty,
            round($totalSubtotal, 2),
            round($totalGst, 2),
            round($totalDiscount, 2),
            round($grandTotal, 2),
            '',
            '',
        ] : null;

        $subtitleLines = array_values(array_filter([
            $eventHeading . '   |   Date Range: ' . $dateRangeLabel,
            $filterSummary !== '' ? $filterSummary : null,
            'Generated: ' . $generatedAt . '   |   Total Orders: ' . $orders->count() . '   |   Grand Total: ' . number_format($grandTotal, 2),
        ]));

        $itemDetailHeaders = [
            '#',
            'Order ID',
            'Event / City',
            'Token',
            'Customer',
            'Mobile',
            'Product Name',
            'Unit Price',
            'Qty',
            'Discount %',
            'Discount',
            'GST %',
            'GST',
            'Line Total',
            'Payment Method',
            'Razorpay Order ID',
            'Razorpay Payment ID',
            'Payment Status',
            'Order Date',
            'Order Notes',
        ];

        $itemDetailWidths = [6, 20, 26, 12, 18, 15, 26, 12, 8, 12, 12, 10, 12, 14, 15, 22, 22, 18, 21, 28];

        $itemTotalQty = array_sum(array_column($itemDetailRows, 8));
        $itemTotalDiscount = array_sum(array_column($itemDetailRows, 10));
        $itemTotalGst = array_sum(array_column($itemDetailRows, 12));
        $itemTotalLine = array_sum(array_column($itemDetailRows, 13));

        $itemDetailTotals = $itemDetailRows !== [] ? [
            '',
            'TOTAL (' . count($itemDetailRows) . ' items)',
            '',
            '',
            '',
            '',
            '',
            '',
            (int) $itemTotalQty,
            '',
            round($itemTotalDiscount, 2),
            '',
            round($itemTotalGst, 2),
            round($itemTotalLine, 2),
            '',
            '',
            '',
            '',
            '',
            '',
        ] : null;

        return $this->excelExporter->downloadWorkbook($fileBase . '.xlsx', [
            [
                'name' => 'Orders Report',
                'title' => $shopName . ' — Orders Report',
                'subtitle_lines' => $subtitleLines,
                'headers' => $headers,
                'rows' => $excelRows,
                'totals_row' => $excelTotals,
                'column_widths' => $excelColWidths,
                'integer_columns' => [0, 7],
                'decimal_columns' => [8, 9, 10, 11],
            ],
            [
                'name' => 'Order Items Detail',
                'title' => $shopName . ' — Detailed Order Items',
                'subtitle_lines' => $subtitleLines,
                'headers' => $itemDetailHeaders,
                'rows' => $itemDetailRows,
                'totals_row' => $itemDetailTotals,
                'column_widths' => $itemDetailWidths,
                'integer_columns' => [0, 8],
                'decimal_columns' => [7, 9, 10, 11, 12, 13],
            ],
        ]);
    }

    /**
     * Build the filtered orders query shared by both index listing and exports.
     *
     * @return array{0: Builder, 1: array<string, string>}
     */
    private function buildFilteredOrdersQuery(Request $request): array
    {
        $search = trim((string) $request->query('search', ''));
        $paymentStatus = (string) $request->query('payment_status', '');
        $dateFrom = (string) $request->query('date_from', '');
        $dateTo = (string) $request->query('date_to', '');
        $eventId = $this->resolveEventFilterString($request);

        $query = Order::query()
            ->when($eventId === 'general', fn ($q) => $q->whereNull('event_id'))
            ->when(ctype_digit($eventId), fn ($q) => $q->where('event_id', (int) $eventId))
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(function ($sub) use ($search): void {
                    $sub->where('order_number', 'like', "%{$search}%")
                        ->orWhere('token_number', 'like', "%{$search}%")
                        ->orWhere('customer_name', 'like', "%{$search}%")
                        ->orWhere('customer_mobile', 'like', "%{$search}%");
                    if (ctype_digit($search)) {
                        $sub->orWhere('id', (int) $search);
                    }
                });
            })
            ->when(array_key_exists($paymentStatus, Order::PAYMENT_STATUSES), function ($q) use ($paymentStatus): void {
                $q->where('payment_status', $paymentStatus);
            })
            ->when($dateFrom !== '', fn ($q) => $q->whereDate('ordered_at', '>=', $dateFrom))
            ->when($dateTo !== '', fn ($q) => $q->whereDate('ordered_at', '<=', $dateTo));

        return [$query, [
            'search' => $search,
            'paymentStatus' => $paymentStatus,
            'dateFrom' => $dateFrom,
            'dateTo' => $dateTo,
            'eventId' => $eventId,
        ]];
    }

    private function formatEventHeading(string $eventId): string
    {
        if (ctype_digit($eventId)) {
            $event = Event::query()->find((int) $eventId);
            if ($event) {
                return "Event: {$event->name} ({$event->code}) — {$event->place}";
            }
        }

        if ($eventId === 'general') {
            return 'Event: General / Non-Event Orders';
        }

        return 'Event: All Events';
    }

    private function formatDateRangeLabel(string $dateFrom, string $dateTo): string
    {
        $fromFormatted = $this->safeFormatDate($dateFrom);
        $toFormatted = $this->safeFormatDate($dateTo);

        if ($fromFormatted !== null && $toFormatted !== null) {
            return "{$fromFormatted} to {$toFormatted}";
        }
        if ($fromFormatted !== null) {
            return "From {$fromFormatted}";
        }
        if ($toFormatted !== null) {
            return "Up to {$toFormatted}";
        }

        return 'All Dates';
    }

    private function safeFormatDate(string $value): ?string
    {
        if (trim($value) === '') {
            return null;
        }

        try {
            return Carbon::parse($value)->format('d M Y');
        } catch (Throwable) {
            return null;
        }
    }

    private function formatExtraFilters(array $filters): string
    {
        $parts = [];
        if ($filters['paymentStatus'] !== '' && array_key_exists($filters['paymentStatus'], Order::PAYMENT_STATUSES)) {
            $parts[] = 'Payment: ' . Order::PAYMENT_STATUSES[$filters['paymentStatus']];
        }
        if ($filters['search'] !== '') {
            $parts[] = 'Search: "' . $filters['search'] . '"';
        }

        return implode(' | ', $parts);
    }

    private function buildExportFilename(string $eventId, string $dateFrom, string $dateTo): string
    {
        $parts = ['orders-report'];

        if (ctype_digit($eventId)) {
            $event = Event::query()->find((int) $eventId);
            if ($event) {
                $parts[] = Str::slug($event->name) ?: ('event-' . $event->id);
            }
        } elseif ($eventId === 'general') {
            $parts[] = 'general';
        }

        if ($dateFrom !== '' || $dateTo !== '') {
            $from = $dateFrom !== '' ? str_replace('-', '', $dateFrom) : 'start';
            $to = $dateTo !== '' ? str_replace('-', '', $dateTo) : 'today';
            $parts[] = "{$from}-to-{$to}";
        } else {
            $parts[] = now()->format('Ymd-His');
        }

        return implode('-', $parts);
    }

    public function show(Order $order): View
    {
        $this->authorizeResourceEvent($order->event_id);
        $order->load(['items', 'payments', 'token', 'event']);

        return view('admin.orders.show', compact('order'));
    }

    public function updateStatus(Request $request, Order $order): RedirectResponse
    {
        $this->authorizeResourceEvent($order->event_id);

        $validated = $request->validate([
            'order_status' => ['required', Rule::in(array_keys(Order::ORDER_STATUSES))],
        ]);

        $newStatus = $validated['order_status'];

        $updatedOrder = DB::transaction(function () use ($order, $newStatus): Order {
            $lockedOrder = Order::query()
                ->with('token')
                ->whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            $transitionError = $lockedOrder->orderStatusTransitionError($newStatus);
            if ($transitionError !== null) {
                throw ValidationException::withMessages([
                    'order_status' => $transitionError,
                ]);
            }

            $updateData = ['order_status' => $newStatus];
            if ($newStatus === Order::STATUS_COMPLETED && ! $lockedOrder->completed_at) {
                $updateData['completed_at'] = now();
            }

            $lockedOrder->update($updateData);

            if ($lockedOrder->token) {
                $tokenStatus = match ($newStatus) {
                    Order::STATUS_PREPARING => Token::STATUS_PREPARING,
                    Order::STATUS_READY_FOR_COLLECTION => Token::STATUS_READY,
                    Order::STATUS_COMPLETED => Token::STATUS_COMPLETED,
                    Order::STATUS_CANCELLED, Order::STATUS_REFUNDED => Token::STATUS_CANCELLED,
                    default => Token::STATUS_ACTIVE,
                };
                $lockedOrder->token->update(['status' => $tokenStatus]);
            }

            return $lockedOrder->fresh();
        });

        return back()->with('success', "Order {$updatedOrder->order_number} updated to " . Order::ORDER_STATUSES[$newStatus] . '.');
    }

    public function printReceipt(Order $order): RedirectResponse
    {
        $this->authorizeResourceEvent($order->event_id);
        $job = $this->printerService->printOrderReceipt($order, false, auth()->id());

        if ($job->status === PrinterJob::STATUS_FAILED) {
            return back()->with('warning', 'Order receipt print job logged as failed: ' . $job->error_message . ' (Order/Token intact).');
        }

        if ($job->status === PrinterJob::STATUS_PENDING) {
            return back()->with('success', "Order receipt for {$order->order_number} queued for Spot Counter print.");
        }

        return back()->with('success', "Order receipt printed for {$order->order_number}.");
    }

    public function reprintToken(Order $order): RedirectResponse
    {
        $this->authorizeResourceEvent($order->event_id);
        if (! $order->token) {
            return back()->with('error', 'No token has been issued for this order yet.');
        }

        $job = $this->printerService->printTokenReceipt($order, $order->token, true, auth()->id());

        if ($job->status === PrinterJob::STATUS_FAILED) {
            return back()->with('warning', 'Token reprint job failed: ' . $job->error_message . ' (No duplicate token created).');
        }

        if ($job->status === PrinterJob::STATUS_PENDING) {
            return back()->with('success', "Token {$order->token->token_number} queued for Spot Counter reprint.");
        }

        return back()->with('success', "Token {$order->token->token_number} reprinted successfully.");
    }

    public function resendWhatsApp(Order $order): RedirectResponse
    {
        $this->authorizeResourceEvent($order->event_id);

        if (! $order->isPaid()) {
            return back()->with('error', 'WhatsApp confirmation can only be sent for paid orders.');
        }

        if (! $this->whatsAppService->isConfigured()) {
            return back()->with('warning', 'MSG91 WhatsApp integration is not enabled or configured.');
        }

        $sent = $this->whatsAppService->sendOrderConfirmation($order, $order->token, true);
        if (! $sent) {
            $reason = $order->fresh()?->whatsapp_error ?: 'Unable to deliver WhatsApp confirmation.';

            return back()->with('warning', 'WhatsApp send failed: ' . $reason);
        }

        return back()->with('success', "WhatsApp confirmation sent to {$order->customer_mobile}.");
    }

    public function previewReceipt(Order $order): View
    {
        $this->authorizeResourceEvent($order->event_id);
        $order->load(['items', 'token', 'latestPayment', 'event']);

        return view('admin.orders.receipt', [
            'order' => $order,
            'printerConfig' => $this->printerService->resolvePrinterConfig($order),
            'currencySymbol' => $this->settings->get('currency_symbol', '₹'),
            'shop' => [
                'name' => $this->settings->get('shop_name', 'SpotPOS Cafe & Bistro'),
                'address' => $this->settings->get('shop_address', ''),
                'phone' => $this->settings->get('shop_contact_number', ''),
                'gstin' => $this->settings->get('gstin', ''),
            ],
        ]);
    }
}
