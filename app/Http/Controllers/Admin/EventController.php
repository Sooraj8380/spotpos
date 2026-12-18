<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\EventRequest;
use App\Models\Event;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Token;
use App\Services\AnalyticsService;
use App\Services\EventLifecycleService;
use App\Services\EventQrCodeService;
use App\Services\ThermalPrinterService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

class EventController extends Controller
{
    public function __construct(
        private readonly EventQrCodeService $qrCodeService,
        private readonly AnalyticsService $analytics,
        private readonly ThermalPrinterService $printerService,
        private readonly EventLifecycleService $eventLifecycle
    ) {
    }

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search', ''));
        $status = (string) $request->query('status', '');

        $events = Event::query()
            ->withCount([
                'orders',
                'tokens',
                'printerJobs',
                'users',
                'products',
                'products as in_stock_products_count' => fn ($q) => $q->where('event_product.stock_status', Product::STOCK_IN_STOCK),
            ])
            ->withSum([
                'orders as paid_revenue' => fn ($query) => $query->where('payment_status', Payment::STATUS_SUCCESS),
            ], 'total_amount')
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($q) use ($search): void {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('code', 'like', "%{$search}%")
                        ->orWhere('place', 'like', "%{$search}%")
                        ->orWhere('address', 'like', "%{$search}%")
                        ->orWhere('phone_number', 'like', "%{$search}%");
                });
            })
            ->when(in_array($status, ['active', 'inactive'], true), function ($query) use ($status): void {
                $query->where('is_active', $status === 'active');
            })
            ->latest('id')
            ->paginate(12)
            ->withQueryString();

        $events->getCollection()->each(fn (Event $event) => $this->ensureQrExists($event));

        return view('admin.events.index', compact('events', 'search', 'status'));
    }

    public function create(): View
    {
        $event = new Event([
            'is_active' => true,
        ]);

        $products = Product::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        return view('admin.events.create', [
            'event' => $event,
            'products' => $products,
            'selectedProductIds' => [],
            'productStockStatuses' => [],
        ]);
    }

    public function store(EventRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $code = Event::generateUniqueCode();
        $payload = $this->qrCodeService->buildPayload($code);
        $productIds = array_values(array_unique(array_map('intval', $validated['product_ids'] ?? [])));

        $event = DB::transaction(function () use ($validated, $code, $payload, $productIds): Event {
            $event = Event::create([
                'code' => $code,
                'token_prefix' => $validated['token_prefix'] ?? null,
                'name' => $validated['name'],
                'place' => $validated['place'],
                'address' => $validated['address'],
                'phone_number' => $validated['phone_number'],
                'details' => $validated['details'] ?? null,
                'qr_payload' => $payload,
                'is_active' => (bool) ($validated['is_active'] ?? true),
                'printer_mode' => $validated['printer_mode'],
                'printer_name' => $validated['printer_name'] ?? null,
                'printer_ip' => $validated['printer_ip'] ?? null,
                'printer_port' => (int) ($validated['printer_port'] ?? 9100),
                'printer_paper_width' => (int) ($validated['printer_paper_width'] ?? 80),
                'printer_auto_print' => (bool) ($validated['printer_auto_print'] ?? true),
                'ended_at' => (bool) ($validated['is_active'] ?? true) ? null : now(),
            ]);

            if ($productIds !== []) {
                $attachData = [];
                foreach ($productIds as $productId) {
                    $attachData[$productId] = ['stock_status' => Product::STOCK_IN_STOCK];
                }
                $event->products()->sync($attachData);
            }

            return $event;
        });

        $qrPath = $this->qrCodeService->generateAndSaveSvg($event);
        $event->update(['qr_code_path' => $qrPath]);

        return redirect()->route('admin.events.index')
            ->with('success', "Event '{$event->name}' created and QR code generated.")
            ->with('created_event_id', $event->id);
    }

    public function show(Event $event): View
    {
        $this->ensureQrExists($event);
        $event->load(['products']);

        $orderStats = $event->orders()
            ->selectRaw(
                'COUNT(*) as total_orders, '
                . "SUM(CASE WHEN payment_status = ? THEN 1 ELSE 0 END) as paid_orders, "
                . "SUM(CASE WHEN payment_status != ? THEN 1 ELSE 0 END) as unpaid_orders, "
                . "COALESCE(SUM(CASE WHEN payment_status = ? THEN total_amount ELSE 0 END), 0) as total_revenue",
                [Payment::STATUS_SUCCESS, Payment::STATUS_SUCCESS, Payment::STATUS_SUCCESS]
            )
            ->first();

        return view('admin.events.show', [
            'event' => $event,
            'totalOrders' => (int) ($orderStats->total_orders ?? 0),
            'paidOrders' => (int) ($orderStats->paid_orders ?? 0),
            'unpaidOrders' => (int) ($orderStats->unpaid_orders ?? 0),
            'totalRevenue' => (float) ($orderStats->total_revenue ?? 0),
            'eventCounts' => $this->eventRecordCounts($event),
        ]);
    }

    public function edit(Event $event): View
    {
        $this->ensureQrExists($event);
        $event->load(['products']);

        $attachedMap = [];
        foreach ($event->products as $attachedProduct) {
            $attachedMap[(int) $attachedProduct->id] = (string) ($attachedProduct->pivot->stock_status ?? Product::STOCK_IN_STOCK);
        }

        $products = Product::query()
            ->where(function ($q) use ($attachedMap): void {
                $q->where('is_active', true);
                if ($attachedMap !== []) {
                    $q->orWhereIn('id', array_keys($attachedMap));
                }
            })
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $printerConfig = $this->printerService->resolvePrinterConfigForEvent($event);

        return view('admin.events.edit', [
            'event' => $event,
            'products' => $products,
            'selectedProductIds' => array_keys($attachedMap),
            'productStockStatuses' => $attachedMap,
            'printerConfig' => $printerConfig,
            'directWindowsSupported' => $this->printerService->isDirectWindowsSpoolerSupported(),
            'usbAgentOnline' => $this->printerService->isUsbAgentOnline($event->id),
            'stallPrintAgentKey' => $event->ensurePrintAgentKey(),
        ]);
    }

    public function update(EventRequest $request, Event $event): RedirectResponse
    {
        $validated = $request->validated();
        $isActive = (bool) ($validated['is_active'] ?? true);
        $wasActive = (bool) $event->is_active;
        $productIds = array_values(array_unique(array_map('intval', $validated['product_ids'] ?? [])));
        $submittedStatuses = $validated['product_stock_statuses'] ?? [];
        $closureResult = ['unassigned_count' => 0, 'deactivated_user_ids' => []];

        DB::transaction(function () use ($event, $validated, $isActive, $wasActive, $productIds, $submittedStatuses, &$closureResult): void {
            $closedAt = $isActive ? null : ($event->ended_at ?? now());

            $event->update([
                'token_prefix' => $validated['token_prefix'] ?? null,
                'name' => $validated['name'],
                'place' => $validated['place'],
                'address' => $validated['address'],
                'phone_number' => $validated['phone_number'],
                'details' => $validated['details'] ?? null,
                'is_active' => $isActive,
                'printer_mode' => $validated['printer_mode'],
                'printer_name' => $validated['printer_name'] ?? null,
                'printer_ip' => $validated['printer_ip'] ?? null,
                'printer_port' => (int) ($validated['printer_port'] ?? 9100),
                'printer_paper_width' => (int) ($validated['printer_paper_width'] ?? 80),
                'printer_auto_print' => (bool) ($validated['printer_auto_print'] ?? true),
                'ended_at' => $closedAt,
            ]);

            if ($wasActive && ! $isActive) {
                $closureResult = $this->eventLifecycle->closeAssignedHandlers($event, $closedAt);
            }

            $existingStatuses = $event->products()
                ->pluck('event_product.stock_status', 'products.id')
                ->mapWithKeys(fn ($status, $id) => [(int) $id => (string) $status])
                ->all();

            $syncData = [];
            foreach ($productIds as $productId) {
                if (! array_key_exists($productId, $existingStatuses)) {
                    $syncData[$productId] = ['stock_status' => Product::STOCK_IN_STOCK];
                } else {
                    $requestedStatus = $submittedStatuses[$productId] ?? $submittedStatuses[(string) $productId] ?? $existingStatuses[$productId];
                    $syncData[$productId] = [
                        'stock_status' => in_array($requestedStatus, [Product::STOCK_IN_STOCK, Product::STOCK_OUT_OF_STOCK], true)
                            ? $requestedStatus
                            : Product::STOCK_IN_STOCK,
                    ];
                }
            }

            $event->products()->sync($syncData);
        });

        $this->ensureQrExists($event);

        $successMessage = "Event '{$event->name}' updated successfully."
            . $this->eventLifecycle->formatClosureSummary($closureResult);

        if ($request->input('_redirect_to') === 'show') {
            return redirect()->route('admin.events.show', $event)
                ->with('success', $successMessage);
        }

        return redirect()->route('admin.events.index')
            ->with('success', $successMessage);
    }

    public function toggleProductStock(Event $event, Product $product): RedirectResponse
    {
        $attached = $event->products()->where('products.id', $product->id)->first();
        if (! $attached) {
            return back()->with('error', "'{$product->name}' is not assigned to event '{$event->name}'.");
        }

        $currentStatus = (string) ($attached->pivot->stock_status ?? Product::STOCK_IN_STOCK);
        $nextStatus = $currentStatus === Product::STOCK_IN_STOCK
            ? Product::STOCK_OUT_OF_STOCK
            : Product::STOCK_IN_STOCK;

        $event->products()->updateExistingPivot($product->id, ['stock_status' => $nextStatus]);

        $label = Product::STOCK_STATUSES[$nextStatus];

        return back()->with('success', "'{$product->name}' marked as {$label} for '{$event->name}'.");
    }

    public function toggleActive(Event $event): RedirectResponse
    {
        $nextActive = ! $event->is_active;
        $closureResult = ['unassigned_count' => 0, 'deactivated_user_ids' => []];

        DB::transaction(function () use ($event, $nextActive, &$closureResult): void {
            $closedAt = $nextActive ? null : now();

            $event->update([
                'is_active' => $nextActive,
                'ended_at' => $closedAt,
            ]);

            if (! $nextActive) {
                $closureResult = $this->eventLifecycle->closeAssignedHandlers($event, $closedAt);
            }
        });

        $message = $nextActive
            ? "Event '{$event->name}' reopened and is now accepting QR orders. Reassign stall handlers if needed."
            : "Event '{$event->name}' has been closed/ended. Historical orders and sales remain intact."
                . $this->eventLifecycle->formatClosureSummary($closureResult);

        return back()->with('success', $message);
    }

    public function destroy(Event $event): RedirectResponse
    {
        $blockedMessage = DB::transaction(function () use ($event): ?string {
            $locked = Event::query()->whereKey($event->id)->lockForUpdate()->firstOrFail();

            $counts = [
                'order(s)' => $locked->orders()->count(),
                'token(s)' => $locked->tokens()->count(),
                'print job(s)' => $locked->printerJobs()->count(),
                'assigned stall handler(s)' => $locked->users()->count(),
            ];

            $parts = [];
            foreach ($counts as $label => $count) {
                if ($count > 0) {
                    $parts[] = "{$count} {$label}";
                }
            }

            if ($parts !== []) {
                return "Cannot delete '{$locked->name}' because it has linked data: " . implode(', ', $parts) . '.';
            }

            $this->qrCodeService->deleteQrCode($locked->qr_code_path);
            $locked->delete();

            return null;
        });

        if ($blockedMessage !== null) {
            return back()->with('error', $blockedMessage);
        }

        return redirect()->route('admin.events.index')
            ->with('success', "Event '{$event->name}' deleted successfully.");
    }

    public function orders(Request $request, Event $event): View
    {
        $this->ensureQrExists($event);

        $search = trim((string) $request->query('search', ''));
        $paymentStatus = (string) $request->query('payment_status', '');
        $dateFrom = (string) $request->query('date_from', '');
        $dateTo = (string) $request->query('date_to', '');

        $orders = $event->orders()
            ->with(['token', 'latestPayment'])
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($q) use ($search): void {
                    $q->where('order_number', 'like', "%{$search}%")
                        ->orWhere('token_number', 'like', "%{$search}%")
                        ->orWhere('customer_name', 'like', "%{$search}%")
                        ->orWhere('customer_mobile', 'like', "%{$search}%");
                    if (ctype_digit($search)) {
                        $q->orWhere('id', (int) $search);
                    }
                });
            })
            ->when(array_key_exists($paymentStatus, Order::PAYMENT_STATUSES), function ($query) use ($paymentStatus): void {
                $query->where('payment_status', $paymentStatus);
            })
            ->when($dateFrom !== '', fn ($q) => $q->whereDate('ordered_at', '>=', $dateFrom))
            ->when($dateTo !== '', fn ($q) => $q->whereDate('ordered_at', '<=', $dateTo))
            ->latest('ordered_at')
            ->paginate(15)
            ->withQueryString();

        $summary = $event->orders()
            ->selectRaw(
                'COUNT(*) as total_orders, '
                . "SUM(CASE WHEN payment_status = ? THEN 1 ELSE 0 END) as paid_orders, "
                . "SUM(CASE WHEN payment_status != ? THEN 1 ELSE 0 END) as unpaid_orders, "
                . "COALESCE(SUM(CASE WHEN payment_status = ? THEN total_amount ELSE 0 END), 0) as total_revenue",
                [Payment::STATUS_SUCCESS, Payment::STATUS_SUCCESS, Payment::STATUS_SUCCESS]
            )
            ->first();

        return view('admin.events.orders', [
            'event' => $event,
            'orders' => $orders,
            'search' => $search,
            'paymentStatus' => $paymentStatus,
            'dateFrom' => $dateFrom,
            'dateTo' => $dateTo,
            'totalOrders' => (int) ($summary->total_orders ?? 0),
            'paidOrders' => (int) ($summary->paid_orders ?? 0),
            'unpaidOrders' => (int) ($summary->unpaid_orders ?? 0),
            'totalRevenue' => (float) ($summary->total_revenue ?? 0),
            'eventCounts' => $this->eventRecordCounts($event),
        ]);
    }

    public function tokens(Request $request, Event $event): View
    {
        $this->ensureQrExists($event);

        $search = trim((string) $request->query('search', ''));
        $paymentStatus = (string) $request->query('payment_status', '');
        $date = (string) $request->query('date', '');

        $tokens = $event->tokens()
            ->with(['order'])
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($sub) use ($search): void {
                    $sub->where('token_number', 'like', "%{$search}%")
                        ->orWhereHas('order', function ($q) use ($search): void {
                            $q->where('order_number', 'like', "%{$search}%")
                                ->orWhere('customer_name', 'like', "%{$search}%")
                                ->orWhere('customer_mobile', 'like', "%{$search}%");
                        });
                });
            })
            ->when(array_key_exists($paymentStatus, Order::PAYMENT_STATUSES), function ($q) use ($paymentStatus): void {
                $q->whereHas('order', fn ($oq) => $oq->where('payment_status', $paymentStatus));
            })
            ->when($date !== '', fn ($q) => $q->whereDate('token_date', $date))
            ->latest('issued_at')
            ->paginate(15)
            ->withQueryString();

        $totalTokens = $event->tokens()->count();
        $paidTokens = $event->tokens()
            ->whereHas('order', fn ($oq) => $oq->where('payment_status', Payment::STATUS_SUCCESS))
            ->count();
        $unpaidTokens = max(0, $totalTokens - $paidTokens);

        return view('admin.events.tokens', [
            'event' => $event,
            'tokens' => $tokens,
            'search' => $search,
            'paymentStatus' => $paymentStatus,
            'date' => $date,
            'totalTokens' => $totalTokens,
            'paidTokens' => $paidTokens,
            'unpaidTokens' => $unpaidTokens,
            'eventCounts' => $this->eventRecordCounts($event),
        ]);
    }

    public function payments(Request $request, Event $event): View
    {
        $this->ensureQrExists($event);

        $search = trim((string) $request->query('search', ''));
        $status = (string) $request->query('status', '');
        $dateFrom = (string) $request->query('date_from', '');
        $dateTo = (string) $request->query('date_to', '');

        $baseQuery = Payment::query()
            ->whereHas('order', fn ($oq) => $oq->where('event_id', $event->id));

        $payments = (clone $baseQuery)
            ->with(['order.token'])
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($sub) use ($search): void {
                    $sub->where('razorpay_order_id', 'like', "%{$search}%")
                        ->orWhere('razorpay_payment_id', 'like', "%{$search}%")
                        ->orWhereHas('order', function ($q) use ($search): void {
                            $q->where('order_number', 'like', "%{$search}%")
                                ->orWhere('customer_name', 'like', "%{$search}%")
                                ->orWhere('customer_mobile', 'like', "%{$search}%");
                        });
                });
            })
            ->when(array_key_exists($status, Payment::STATUSES), fn ($q) => $q->where('status', $status))
            ->when($dateFrom !== '', fn ($q) => $q->whereDate('created_at', '>=', $dateFrom))
            ->when($dateTo !== '', fn ($q) => $q->whereDate('created_at', '<=', $dateTo))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        $summary = (clone $baseQuery)
            ->selectRaw(
                'COUNT(*) as total_payments, '
                . "SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as success_payments, "
                . "SUM(CASE WHEN status IN (?, ?) THEN 1 ELSE 0 END) as pending_or_failed, "
                . "COALESCE(SUM(CASE WHEN status = ? THEN amount ELSE 0 END), 0) as total_collected",
                [
                    Payment::STATUS_SUCCESS,
                    Payment::STATUS_PENDING,
                    Payment::STATUS_FAILED,
                    Payment::STATUS_SUCCESS,
                ]
            )
            ->first();

        return view('admin.events.payments', [
            'event' => $event,
            'payments' => $payments,
            'search' => $search,
            'status' => $status,
            'dateFrom' => $dateFrom,
            'dateTo' => $dateTo,
            'totalPayments' => (int) ($summary->total_payments ?? 0),
            'successPayments' => (int) ($summary->success_payments ?? 0),
            'pendingOrFailed' => (int) ($summary->pending_or_failed ?? 0),
            'totalCollected' => (float) ($summary->total_collected ?? 0),
            'eventCounts' => $this->eventRecordCounts($event),
        ]);
    }

    public function orderAnalytics(Request $request, Event $event): View
    {
        $this->ensureQrExists($event);

        $defaultEnd = now()->endOfDay();
        $defaultStart = now()->subDays(13)->startOfDay();
        if ($event->created_at && $event->created_at->lt($defaultStart) && $event->created_at->diffInDays($defaultEnd) <= 365) {
            $defaultStart = $event->created_at->copy()->startOfDay();
        }

        [$startDate, $endDate] = $this->analytics->resolveDateRange(
            $request->query('start_date'),
            $request->query('end_date'),
            $defaultStart,
            $defaultEnd
        );

        $report = $this->analytics->getOrderAnalytics($startDate, $endDate, $event->id);

        return view('admin.events.order-analytics', [
            'event' => $event,
            'report' => $report,
            'startDate' => $startDate->toDateString(),
            'endDate' => $endDate->toDateString(),
            'eventCounts' => $this->eventRecordCounts($event),
        ]);
    }

    public function salesAnalytics(Request $request, Event $event): View
    {
        $this->ensureQrExists($event);

        $defaultEnd = now()->endOfDay();
        $defaultStart = now()->subDays(29)->startOfDay();
        if ($event->created_at && $event->created_at->lt($defaultStart) && $event->created_at->diffInDays($defaultEnd) <= 365) {
            $defaultStart = $event->created_at->copy()->startOfDay();
        }

        [$startDate, $endDate] = $this->analytics->resolveDateRange(
            $request->query('start_date'),
            $request->query('end_date'),
            $defaultStart,
            $defaultEnd
        );

        $rawStatus = (string) $request->query('payment_status', 'all');
        $paymentStatus = ($rawStatus === 'all' || array_key_exists($rawStatus, Payment::STATUSES))
            ? $rawStatus
            : 'all';

        $report = $this->analytics->getSalesAnalytics($startDate, $endDate, $paymentStatus, $event->id);

        return view('admin.events.sales-analytics', [
            'event' => $event,
            'report' => $report,
            'startDate' => $startDate->toDateString(),
            'endDate' => $endDate->toDateString(),
            'paymentStatus' => $paymentStatus,
            'selectedEventId' => $event->id,
            'eventCounts' => $this->eventRecordCounts($event),
        ]);
    }

    public function downloadQr(Request $request, Event $event): Response
    {
        $this->ensureQrExists($event);

        $format = strtolower((string) $request->query('format', 'svg'));
        $safeSlug = Str::slug($event->name) ?: 'event';
        $baseName = $safeSlug . '-' . strtolower($event->code) . '-qr';

        if ($format === 'png') {
            $png = $this->qrCodeService->renderPng($event->qr_payload);

            return response($png, 200, [
                'Content-Type' => 'image/png',
                'Content-Disposition' => 'attachment; filename="' . $baseName . '.png"',
            ]);
        }

        $svg = Storage::disk('public')->get($event->qr_code_path);

        return response($svg, 200, [
            'Content-Type' => 'image/svg+xml',
            'Content-Disposition' => 'attachment; filename="' . $baseName . '.svg"',
        ]);
    }

    /**
     * Get record counts strictly scoped to the given event for navigation tabs.
     *
     * @return array{orders: int, tokens: int, payments: int}
     */
    private function eventRecordCounts(Event $event): array
    {
        return [
            'orders' => $event->orders()->count(),
            'tokens' => $event->tokens()->count(),
            'payments' => Payment::query()
                ->whereHas('order', fn ($oq) => $oq->where('event_id', $event->id))
                ->count(),
        ];
    }

    private function ensureQrExists(Event $event): void
    {
        $expectedPayload = $this->qrCodeService->buildPayload($event->code);
        $updates = [];

        if ($event->qr_payload !== $expectedPayload) {
            $event->qr_payload = $expectedPayload;
            $updates['qr_payload'] = $expectedPayload;
            $event->qr_code_path = $this->qrCodeService->generateAndSaveSvg($event);
            $updates['qr_code_path'] = $event->qr_code_path;
        } elseif (empty($event->qr_code_path) || ! Storage::disk('public')->exists($event->qr_code_path)) {
            $event->qr_code_path = $this->qrCodeService->generateAndSaveSvg($event);
            $updates['qr_code_path'] = $event->qr_code_path;
        }

        if (! empty($updates)) {
            $event->update($updates);
        }
    }
}
