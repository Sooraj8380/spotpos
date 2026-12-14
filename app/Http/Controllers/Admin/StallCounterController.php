<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Api\V1\StallPrintAgentController;
use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PrinterJob;
use App\Models\Product;
use App\Models\Token;
use App\Services\AnalyticsService;
use App\Services\SettingService;
use App\Services\ThermalPrinterService;
use App\Services\WindowsPrintConnectorService;
use App\Support\ResolvesEventScope;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class StallCounterController extends Controller
{
    use ResolvesEventScope;

    public function __construct(
        private readonly ThermalPrinterService $printerService,
        private readonly AnalyticsService $analytics,
        private readonly SettingService $settings,
        private readonly WindowsPrintConnectorService $printConnector
    ) {
    }

    public function index(Request $request): View|RedirectResponse
    {
        if (! $this->isStallHandler()) {
            return redirect()->route('admin.dashboard');
        }

        $availableEvents = $this->availableEventsForCurrentUser(false);
        $selectedEventId = $this->resolveScopedEventId($request, true);

        if (! $this->isStallHandler() && $selectedEventId === null && $availableEvents->isNotEmpty()) {
            $firstActive = $availableEvents->firstWhere('is_active', true) ?? $availableEvents->first();
            $selectedEventId = $firstActive?->id;
        }

        $currentEvent = $selectedEventId
            ? Event::query()->find($selectedEventId)
            : null;

        $eventProducts = $currentEvent
            ? $currentEvent->products()->where('products.is_active', true)->get()
            : collect();

        $printerConfig = $currentEvent ? $this->printerService->resolvePrinterConfigForEvent($currentEvent) : null;
        $usesSpotPull = $printerConfig ? $this->printerService->isSpotPullDriver($printerConfig['driver']) : false;
        $usesBrowserAutoPrint = $currentEvent ? $this->printerService->shouldUseBrowserAutoPrint($currentEvent, $printerConfig) : false;
        $printerDiagnostics = $currentEvent ? $this->buildPrinterDiagnostics($currentEvent) : null;

        return view('admin.stall.counter', [
            'currentEvent' => $currentEvent,
            'availableEvents' => $availableEvents,
            'isStallHandler' => $this->isStallHandler(),
            'eventSummary' => $currentEvent ? $this->buildEventSummary($currentEvent->id) : null,
            'eventProducts' => $eventProducts,
            'printerConfig' => $printerConfig,
            'usesSpotPull' => $usesSpotPull,
            'usesBrowserAutoPrint' => $usesBrowserAutoPrint,
            'directWindowsSupported' => $this->printerService->isDirectWindowsSpoolerSupported(),
            'stallPrintAgentKey' => $currentEvent?->ensurePrintAgentKey(),
            'printerDiagnostics' => $printerDiagnostics,
        ]);
    }

    public function logs(Request $request): View
    {
        if (! $this->isStallHandler()) {
            abort(403, 'Print Logs section is only available for assigned stall staff.');
        }

        $selectedEventId = $this->resolveScopedEventId($request, true);
        $currentEvent = $selectedEventId
            ? Event::query()->find($selectedEventId)
            : null;

        $printerConfig = $currentEvent ? $this->printerService->resolvePrinterConfigForEvent($currentEvent) : null;
        $usesSpotPull = $printerConfig ? $this->printerService->isSpotPullDriver($printerConfig['driver']) : false;
        $usesBrowserAutoPrint = $currentEvent ? $this->printerService->shouldUseBrowserAutoPrint($currentEvent, $printerConfig) : false;
        $printerDiagnostics = $currentEvent ? $this->buildPrinterDiagnostics($currentEvent) : null;

        return view('admin.stall.logs', [
            'currentEvent' => $currentEvent,
            'printerConfig' => $printerConfig,
            'usesSpotPull' => $usesSpotPull,
            'usesBrowserAutoPrint' => $usesBrowserAutoPrint,
            'directWindowsSupported' => $this->printerService->isDirectWindowsSpoolerSupported(),
            'stallPrintAgentKey' => $currentEvent?->ensurePrintAgentKey(),
            'printerDiagnostics' => $printerDiagnostics,
        ]);
    }

    public function downloadPrintAgent(Request $request): Response
    {
        $eventId = $this->resolveScopedEventId($request, true);
        if (! $eventId) {
            abort(404, 'No active stall event selected.');
        }

        $event = Event::query()->findOrFail($eventId);
        $this->authorizeResourceEvent($event->id);

        $serverUrl = rtrim(url('/'), '/');
        $config = $this->printerService->resolvePrinterConfigForEvent($event);
        $package = $this->printConnector->buildConnectorZip($event, $serverUrl, $config['printer_name'] ?? null);

        return response($package['content'], 200, [
            'Content-Type' => 'application/zip',
            'Content-Disposition' => 'attachment; filename="' . $package['filename'] . '"',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }

    public function sendTestPrint(Request $request): JsonResponse|RedirectResponse
    {
        $eventId = $this->resolveScopedEventId($request, true);
        if (! $eventId) {
            if ($request->expectsJson()) {
                return response()->json(['status' => 'error', 'message' => 'No active stall event selected.'], 404);
            }

            return back()->with('error', 'No active stall event selected.');
        }

        $event = Event::query()->findOrFail($eventId);
        $this->authorizeResourceEvent($event->id);

        try {
            $result = $this->printerService->dispatchTestPrint($event);

            if ($request->expectsJson()) {
                return response()->json($result);
            }

            return back()->with('success', $result['message']);
        } catch (\Throwable $e) {
            if ($request->expectsJson()) {
                return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
            }

            return back()->with('warning', 'Test print failed: ' . $e->getMessage());
        }
    }

    public function products(Request $request): View|RedirectResponse
    {
        if (! $this->isStallHandler()) {
            return redirect()->route('admin.products.index');
        }

        $selectedEventId = $this->resolveScopedEventId($request, false);
        $currentEvent = $selectedEventId
            ? Event::query()->find($selectedEventId)
            : null;

        $search = trim((string) $request->query('search', ''));
        $stockStatus = (string) $request->query('stock_status', '');
        $events = $this->filterEventsForCurrentUser($request);

        $products = collect();
        $totalCount = 0;
        $inStockCount = 0;
        $outOfStockCount = 0;

        if ($currentEvent) {
            $baseQuery = $currentEvent->products()->where('products.is_active', true);

            $totalCount = (clone $baseQuery)->count();
            $inStockCount = (clone $baseQuery)
                ->wherePivot('stock_status', Product::STOCK_IN_STOCK)
                ->count();
            $outOfStockCount = max(0, $totalCount - $inStockCount);

            $products = (clone $baseQuery)
                ->when($search !== '', function ($query) use ($search): void {
                    $query->where(function ($q) use ($search): void {
                        $q->where('products.name', 'like', "%{$search}%")
                            ->orWhere('products.description', 'like', "%{$search}%");
                    });
                })
                ->when(in_array($stockStatus, [Product::STOCK_IN_STOCK, Product::STOCK_OUT_OF_STOCK], true), function ($query) use ($stockStatus): void {
                    $query->wherePivot('stock_status', $stockStatus);
                })
                ->orderBy('products.sort_order')
                ->orderBy('products.name')
                ->paginate(15)
                ->withQueryString();
        }

        return view('admin.stall.products', [
            'currentEvent' => $currentEvent,
            'events' => $events,
            'products' => $products,
            'search' => $search,
            'stockStatus' => $stockStatus,
            'totalCount' => $totalCount,
            'inStockCount' => $inStockCount,
            'outOfStockCount' => $outOfStockCount,
            'isStallHandler' => true,
        ]);
    }

    public function toggleProductStock(Event $event, Product $product): RedirectResponse
    {
        $this->authorizeResourceEvent($event->id);

        $attached = $event->products()->where('products.id', $product->id)->first();
        if (! $attached) {
            return back()->with('error', "'{$product->name}' is not assigned to '{$event->name}'.");
        }

        $currentStatus = (string) ($attached->pivot->stock_status ?? Product::STOCK_IN_STOCK);
        $nextStatus = $currentStatus === Product::STOCK_IN_STOCK
            ? Product::STOCK_OUT_OF_STOCK
            : Product::STOCK_IN_STOCK;

        $event->products()->updateExistingPivot($product->id, ['stock_status' => $nextStatus]);

        $label = Product::STOCK_STATUSES[$nextStatus];

        return back()->with('success', "'{$product->name}' marked as {$label} for '{$event->name}'.");
    }

    public function switchEvent(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'event_id' => ['required', 'integer', 'exists:events,id'],
        ]);

        $eventId = (int) $validated['event_id'];
        $this->authorizeResourceEvent($eventId);
        $request->session()->put('active_stall_event_id', $eventId);

        $event = Event::query()->find($eventId);
        $message = $event ? "Switched active stall to '{$event->name}'." : 'Switched active event workspace.';

        if ($request->boolean('_redirect_back')) {
            $previousUrl = url()->previous();
            if ($previousUrl !== '' && ! str_contains($previousUrl, '/stall/select')) {
                return redirect()->to($this->replaceEventQueryParam($previousUrl, $eventId))
                    ->with('success', $message);
            }
        }

        return redirect()->route('admin.stall.counter', ['event_id' => $eventId])
            ->with('success', $message);
    }

    private function replaceEventQueryParam(string $url, int $eventId): string
    {
        $parts = parse_url($url);
        if (! is_array($parts) || ! isset($parts['path'])) {
            return route('admin.stall.counter', ['event_id' => $eventId]);
        }

        $query = [];
        if (! empty($parts['query'])) {
            parse_str($parts['query'], $query);
        }

        if (array_key_exists('event_id', $query)) {
            $query['event_id'] = (string) $eventId;
        }

        $rebuilt = '';
        if (! empty($parts['scheme']) && ! empty($parts['host'])) {
            $rebuilt .= $parts['scheme'] . '://' . $parts['host'];
            if (! empty($parts['port'])) {
                $rebuilt .= ':' . $parts['port'];
            }
        }
        $rebuilt .= $parts['path'];
        if ($query !== []) {
            $rebuilt .= '?' . http_build_query($query);
        }

        return $rebuilt;
    }

    public function feed(Request $request): JsonResponse
    {
        $eventId = $this->resolveScopedEventId($request, true);
        if (! $eventId) {
            return response()->json([
                'event' => null,
                'tokens' => [],
                'printer_jobs' => [],
                'counts' => ['total_today' => 0, 'paid_today' => 0, 'printed_today' => 0, 'pending_prints' => 0],
                'summary' => null,
            ]);
        }

        $event = Event::query()->find($eventId);
        $diagnostics = $event ? $this->buildPrinterDiagnostics($event) : null;

        $todayTokens = Token::query()
            ->with(['order.items', 'order.latestPayment'])
            ->where('event_id', $eventId)
            ->whereDate('token_date', today())
            ->whereHas('order', fn ($q) => $q->where('payment_status', Payment::STATUS_SUCCESS))
            ->latest('issued_at')
            ->get()
            ->map(fn (Token $t) => $this->serializeToken($t));

        $printerJobs = PrinterJob::query()
            ->with(['token', 'order'])
            ->where('event_id', $eventId)
            ->latest('updated_at')
            ->limit(40)
            ->get()
            ->map(fn (PrinterJob $job) => [
                'id' => $job->id,
                'token_id' => $job->token_id,
                'token_number' => $job->token?->token_number,
                'order_number' => $job->order?->order_number,
                'customer_name' => $job->order?->customer_name,
                'job_type' => $job->job_type,
                'printer_name' => $job->printer_name,
                'dispatch_mode' => $job->dispatch_mode,
                'status' => $job->status,
                'error_message' => $job->error_message,
                'reason' => $this->resolveJobReason($job, $diagnostics),
                'attempts' => $job->attempts,
                'created_at' => $job->created_at?->format('h:i:s A'),
                'printed_at' => $job->printed_at?->format('h:i:s A'),
                'updated_at' => $job->updated_at?->format('h:i:s A'),
                'receipt_url' => $job->token_id
                    ? route('admin.tokens.receipt', ['token' => $job->token_id, 'reprint' => $job->job_type === PrinterJob::TYPE_REPRINT_TOKEN ? 1 : 0])
                    : ($job->order_id ? route('admin.orders.receipt.preview', $job->order_id) : null),
                'ack_url' => route('admin.stall.print-jobs.ack', $job),
                'retry_url' => route('admin.stall.print-jobs.retry', $job),
            ]);

        $recentCutoff = now()->subHours(24);
        $pendingPrints = PrinterJob::query()
            ->where('event_id', $eventId)
            ->where('dispatch_mode', PrinterJob::DISPATCH_SPOT_PULL)
            ->whereIn('status', [PrinterJob::STATUS_PENDING, PrinterJob::STATUS_PRINTING])
            ->where('updated_at', '>=', $recentCutoff)
            ->count();

        $failedPrints = PrinterJob::query()
            ->where('event_id', $eventId)
            ->where('status', PrinterJob::STATUS_FAILED)
            ->where('updated_at', '>=', $recentCutoff)
            ->count();

        $printedJobs = PrinterJob::query()
            ->where('event_id', $eventId)
            ->where('status', PrinterJob::STATUS_SUCCESS)
            ->where('updated_at', '>=', $recentCutoff)
            ->count();

        return response()->json([
            'event' => $event ? [
                'id' => $event->id,
                'name' => $event->name,
                'code' => $event->code,
                'place' => $event->place,
                'is_active' => $event->is_active,
                'printer_mode' => $event->printer_mode,
                'printer_name' => $event->printer_name,
                'printer_paper_width' => (int) ($event->printer_paper_width ?: 80),
                'printer_auto_print' => (bool) $event->printer_auto_print,
            ] : null,
            'tokens' => $todayTokens,
            'printer_jobs' => $printerJobs,
            'printer_diagnostics' => $diagnostics,
            'counts' => [
                'total_today' => $todayTokens->count(),
                'paid_today' => $todayTokens->where('payment_status', Payment::STATUS_SUCCESS)->count(),
                'printed_today' => $todayTokens->filter(fn (array $t) => (int) $t['printed_count'] > 0)->count(),
                'pending_prints' => $pendingPrints,
                'failed_prints' => $failedPrints,
                'printed_jobs' => $printedJobs,
            ],
            'summary' => $this->buildEventSummary($eventId),
        ]);
    }

    public function printQueue(Request $request): JsonResponse
    {
        $eventId = $this->resolveScopedEventId($request, true);
        if (! $eventId) {
            return response()->json(['jobs' => []]);
        }

        $event = Event::query()->find($eventId);
        if (! $event) {
            return response()->json(['jobs' => []]);
        }

        $config = $this->printerService->resolvePrinterConfigForEvent($event);
        if (! $this->printerService->shouldUseBrowserAutoPrint($event, $config)) {
            return response()->json([
                'jobs' => [],
                'paused_for_agent' => $this->printerService->isUsbAgentOnline($event->id),
            ]);
        }

        $recentCutoff = now()->subHours(24);
        $staleClaimCutoff = now()->subSeconds(45);

        $claimed = DB::transaction(function () use ($eventId, $recentCutoff, $staleClaimCutoff) {
            $jobs = PrinterJob::query()
                ->with(['token', 'order.items', 'event'])
                ->where('event_id', $eventId)
                ->where('dispatch_mode', PrinterJob::DISPATCH_SPOT_PULL)
                ->where(function ($q) use ($recentCutoff, $staleClaimCutoff): void {
                    $q->where(function ($pendingQ) use ($recentCutoff): void {
                        $pendingQ->where('status', PrinterJob::STATUS_PENDING)
                            ->where('updated_at', '>=', $recentCutoff);
                    })->orWhere(function ($staleQ) use ($staleClaimCutoff): void {
                        $staleQ->where('status', PrinterJob::STATUS_PRINTING)
                            ->whereNotNull('claimed_at')
                            ->where('claimed_at', '<=', $staleClaimCutoff)
                            ->where('attempts', '<', 3);
                    });
                })
                ->orderBy('id')
                ->limit(5)
                ->lockForUpdate()
                ->get();

            foreach ($jobs as $job) {
                $isReclaim = $job->status === PrinterJob::STATUS_PRINTING;
                $job->update([
                    'status' => PrinterJob::STATUS_PRINTING,
                    'claimed_at' => now(),
                    'attempts' => $isReclaim ? ((int) $job->attempts + 1) : max(1, (int) $job->attempts),
                ]);
            }

            return $jobs;
        });

        $payload = $claimed->map(function (PrinterJob $job): array {
            $isReprint = in_array($job->job_type, [PrinterJob::TYPE_REPRINT_TOKEN, PrinterJob::TYPE_REPRINT_ORDER], true);

            return [
                'id' => $job->id,
                'event_id' => $job->event_id,
                'event_name' => $job->event?->name,
                'event_place' => $job->event?->place,
                'printer_name' => $job->printer_name,
                'paper_width' => (int) ($job->event?->printer_paper_width ?: 80),
                'attempts' => (int) $job->attempts,
                'token_id' => $job->token_id,
                'token_number' => $job->token?->token_number,
                'order_number' => $job->order?->order_number,
                'customer_name' => $job->order?->customer_name,
                'total_amount' => $job->order ? number_format((float) $job->order->total_amount, 2) : null,
                'receipt_url' => $job->token_id
                    ? route('admin.tokens.receipt', ['token' => $job->token_id, 'reprint' => $isReprint ? 1 : 0])
                    : ($job->order_id ? route('admin.orders.receipt.preview', $job->order_id) : null),
                'ack_url' => route('admin.stall.print-jobs.ack', $job),
                'items' => $job->order?->items?->map(fn ($i) => [
                    'name' => $i->product_name,
                    'qty' => $i->quantity,
                ])->values()->all() ?? [],
            ];
        })->values();

        return response()->json(['jobs' => $payload]);
    }

    public function ackPrintJob(Request $request, PrinterJob $printerJob): JsonResponse
    {
        $this->authorizeResourceEvent($printerJob->event_id);

        $validated = $request->validate([
            'status' => ['required', 'in:success,failed'],
            'error_message' => ['nullable', 'string', 'max:500'],
            'printer_name' => ['nullable', 'string', 'max:100'],
        ]);

        $updated = DB::transaction(function () use ($printerJob, $validated): PrinterJob {
            $locked = PrinterJob::query()->whereKey($printerJob->id)->lockForUpdate()->firstOrFail();
            $wasSuccess = $locked->status === PrinterJob::STATUS_SUCCESS;

            if ($validated['status'] === 'success') {
                $locked->update([
                    'printer_name' => ! empty($validated['printer_name']) ? $validated['printer_name'] : $locked->printer_name,
                    'status' => PrinterJob::STATUS_SUCCESS,
                    'printed_at' => now(),
                    'printed_by' => auth()->id(),
                    'error_message' => null,
                ]);

                if (
                    ! $wasSuccess
                    && $locked->token_id
                    && in_array($locked->job_type, [PrinterJob::TYPE_TOKEN_RECEIPT, PrinterJob::TYPE_REPRINT_TOKEN], true)
                ) {
                    $token = Token::query()->find($locked->token_id);
                    if ($token) {
                        $token->increment('printed_count');
                        $token->update(['last_printed_at' => now()]);
                    }
                }
            } else {
                $locked->update([
                    'status' => PrinterJob::STATUS_FAILED,
                    'error_message' => $validated['error_message'] ?? 'Spot counter browser print failed or cancelled.',
                ]);
            }

            return $locked->fresh();
        });

        return response()->json([
            'status' => 'ok',
            'job' => [
                'id' => $updated->id,
                'status' => $updated->status,
            ],
        ]);
    }

    public function retryPrintJob(PrinterJob $printerJob): JsonResponse|RedirectResponse
    {
        $this->authorizeResourceEvent($printerJob->event_id);

        if ($printerJob->dispatch_mode === PrinterJob::DISPATCH_SPOT_PULL) {
            $printerJob->update([
                'status' => PrinterJob::STATUS_PENDING,
                'claimed_at' => null,
                'error_message' => null,
                'attempts' => (int) $printerJob->attempts + 1,
            ]);

            if (request()->expectsJson()) {
                return response()->json(['status' => 'queued', 'job_id' => $printerJob->id]);
            }

            return back()->with('success', 'Print job re-queued for Spot Counter.');
        }

        $printerJob->loadMissing(['order', 'token']);
        if ($printerJob->token && $printerJob->order) {
            $newJob = $this->printerService->printTokenReceipt($printerJob->order, $printerJob->token, true, auth()->id());

            if (request()->expectsJson()) {
                return response()->json(['status' => $newJob->status, 'job_id' => $newJob->id]);
            }

            return back()->with(
                $newJob->status === PrinterJob::STATUS_FAILED ? 'warning' : 'success',
                $newJob->status === PrinterJob::STATUS_FAILED
                    ? 'Retry failed: ' . $newJob->error_message
                    : 'Token reprinted successfully.'
            );
        }

        return back()->with('error', 'Unable to retry this print job.');
    }

    private function buildEventSummary(int $eventId): array
    {
        $dashboardData = $this->analytics->getDashboardData($eventId);
        $cards = $dashboardData['cards'];
        $paidOrders = (int) $cards['completed_orders'];
        $totalSales = (float) $cards['total_sales'];

        return [
            'total_orders' => (int) $cards['total_orders'],
            'todays_orders' => (int) $cards['todays_orders'],
            'paid_orders' => $paidOrders,
            'pending_orders' => (int) $cards['pending_orders'],
            'total_sales' => round($totalSales, 2),
            'todays_sales' => round((float) $cards['todays_sales'], 2),
            'avg_order_value' => $paidOrders > 0 ? round($totalSales / $paidOrders, 2) : 0.0,
            'payment_status_overview' => $dashboardData['payment_status_overview'],
            'best_selling_products' => $dashboardData['best_selling_products']->map(fn ($item): array => [
                'product_name' => $item->product_name,
                'total_qty' => (int) $item->total_qty,
                'gst_collected' => round((float) $item->gst_collected, 2),
                'revenue' => round((float) $item->revenue, 2),
            ])->values()->all(),
        ];
    }

    private function serializeToken(Token $t): array
    {
        $order = $t->order;
        $payment = $order?->latestPayment;

        return [
            'id' => $t->id,
            'token_number' => $t->token_number,
            'sequence_number' => $t->sequence_number,
            'payment_status' => $order?->payment_status,
            'payment_status_label' => $order ? $order->paymentStatusLabel() : 'Unknown',
            'payment_badge_class' => $order ? $order->paymentStatusBadgeClass() : 'badge-soft-secondary',
            'razorpay_payment_id' => $payment?->razorpay_payment_id,
            'payment_method' => $payment?->methodSummary(),
            'acquirer_rrn' => $payment?->acquirer_rrn,
            'issued_at' => $t->issued_at?->format('h:i A'),
            'printed_count' => $t->printed_count,
            'order_id' => $t->order_id,
            'order_number' => $order?->order_number,
            'customer_name' => $order?->customer_name,
            'customer_mobile' => $order?->customer_mobile,
            'total_amount' => number_format((float) ($order?->total_amount ?? 0), 2),
            'items' => $order?->items?->map(fn ($i) => [
                'name' => $i->product_name,
                'qty' => $i->quantity,
            ])->values()->all() ?? [],
            'print_url' => route('admin.tokens.print', $t),
            'receipt_url' => route('admin.tokens.receipt', $t),
            'show_url' => route('admin.tokens.show', $t),
            'order_url' => $t->order_id ? route('admin.orders.show', $t->order_id) : null,
        ];
    }

    /**
     * Build live print-queue diagnostics & human-readable reason if jobs are not printing.
     *
     * @return array<string, mixed>
     */
    private function buildPrinterDiagnostics(Event $event): array
    {
        $config = $this->printerService->resolvePrinterConfigForEvent($event);
        $driver = $config['driver'];
        $configuredDriver = (string) ($config['configured_driver'] ?? $driver);
        $printerName = $config['printer_name'] !== '' ? $config['printer_name'] : 'POS-80C';
        $autoPrint = (bool) $config['auto_print'];
        $directWindowsSupported = $this->printerService->isDirectWindowsSpoolerSupported();
        $supportsUsbAgent = ! $directWindowsSupported && in_array($configuredDriver, ['auto', 'windows_usb'], true);
        $browserAutoPrint = $this->printerService->shouldUseBrowserAutoPrint($event, $config);

        $recentCutoff = now()->subHours(24);
        $pendingCount = PrinterJob::query()
            ->where('event_id', $event->id)
            ->whereIn('status', [PrinterJob::STATUS_PENDING, PrinterJob::STATUS_PRINTING])
            ->where('updated_at', '>=', $recentCutoff)
            ->count();
        $failedCount = PrinterJob::query()
            ->where('event_id', $event->id)
            ->where('status', PrinterJob::STATUS_FAILED)
            ->where('updated_at', '>=', $recentCutoff)
            ->count();
        $latestFailed = PrinterJob::query()
            ->where('event_id', $event->id)
            ->where('status', PrinterJob::STATUS_FAILED)
            ->latest('updated_at')
            ->first();

        $heartbeat = Cache::get(StallPrintAgentController::heartbeatCacheKey($event->id));
        $seenAt = is_array($heartbeat) && ! empty($heartbeat['seen_at'])
            ? Carbon::parse($heartbeat['seen_at'])
            : null;
        $agentOnline = $seenAt !== null && $seenAt->greaterThanOrEqualTo(now()->subSeconds(20));

        $reason = null;
        $level = 'ok';

        if (! $autoPrint) {
            $level = 'warning';
            $reason = 'Auto-print is disabled for this event. Turn on "Auto-print token automatically when order is placed" in Edit Event.';
        } elseif ($driver === 'log') {
            $level = 'warning';
            $reason = 'Printer mode is set to Log Only (Dry Run). Jobs are only written to laravel.log and not sent to ' . $printerName . '.';
        } elseif ($driver === 'network' && $config['ip'] === '') {
            $level = 'danger';
            $reason = 'Network printer IP address is missing.';
        } elseif ($supportsUsbAgent && $agentOnline) {
            if ($failedCount > 0 && $latestFailed?->error_message) {
                $level = 'danger';
                $reason = 'Silent Print Connector is online, but printing failed on ' . $printerName . ': ' . $latestFailed->error_message;
            } elseif ($pendingCount > 0) {
                $level = 'warning';
                $reason = 'Silent Print Connector is online — ' . $pendingCount . ' job(s) waiting for ' . $printerName . ' response.';
            } else {
                $reason = 'Silent Print Connector online (' . $printerName . ', last checked ' . $seenAt->diffForHumans() . ') — zero-popup auto-print ready.';
            }
        } elseif ($failedCount > 0 && $latestFailed?->error_message) {
            $level = 'danger';
            $reason = 'Last print job failed: ' . $latestFailed->error_message;
        } elseif ($browserAutoPrint) {
            if ($pendingCount > 0) {
                $level = 'warning';
                $reason = 'Browser Print Fallback active for ' . $printerName . ' — ' . $pendingCount . ' job(s) queued.';
            } else {
                $reason = 'Browser Print Fallback active for ' . $printerName . '. Switch Print Mode to Smart Auto-Print with the Silent Print Connector for zero-popup printing.';
            }
        } elseif ($supportsUsbAgent && ! $agentOnline) {
            $level = ($pendingCount > 0 || $failedCount > 0) ? 'danger' : 'warning';
            $lastSeenHint = $seenAt ? ('Last seen ' . $seenAt->diffForHumans() . '.') : 'Not connected yet.';
            $reason = 'Silent Windows Print Connector is offline (' . $lastSeenHint . ') — open Printer Setup to download and run Install-and-Start-Printer.bat once on the stall PC.';
        } else {
            $reason = 'Direct Windows spooler active on local host (' . $printerName . ').';
        }

        return [
            'driver' => $driver,
            'configured_driver' => $configuredDriver,
            'printer_name' => $printerName,
            'auto_print' => $autoPrint,
            'uses_windows_agent' => $supportsUsbAgent,
            'browser_auto_print' => $browserAutoPrint,
            'agent_online' => $agentOnline,
            'agent_last_seen' => $seenAt?->diffForHumans(),
            'agent_last_seen_time' => $seenAt?->format('h:i:s A'),
            'agent_ip' => is_array($heartbeat) ? ($heartbeat['ip'] ?? null) : null,
            'pending_count' => $pendingCount,
            'failed_count' => $failedCount,
            'level' => $level,
            'reason' => $reason,
        ];
    }

    /**
     * Human-readable reason explaining why a specific print job is pending, printing, or failed.
     *
     * @param  array<string, mixed>|null  $diagnostics
     */
    private function resolveJobReason(PrinterJob $job, ?array $diagnostics): string
    {
        if ($job->status === PrinterJob::STATUS_FAILED) {
            return trim((string) ($job->error_message ?: 'Printer returned a failure without details.'));
        }

        if ($job->status === PrinterJob::STATUS_SUCCESS) {
            $printer = $job->printer_name ?: ($diagnostics['printer_name'] ?? 'POS-80C');

            return 'Printed to ' . $printer . ($job->printed_at ? ' at ' . $job->printed_at->format('h:i:s A') : '');
        }

        if ($job->status === PrinterJob::STATUS_PRINTING) {
            if ($job->dispatch_mode === PrinterJob::DISPATCH_SPOT_PULL) {
                return 'Claimed for printing (attempt ' . max(1, (int) $job->attempts) . ') — waiting for ' . ($job->printer_name ?: 'POS-80C') . ' confirmation.';
            }

            return 'Sending raw ESC/POS bytes to ' . ($job->printer_name ?: 'POS-80C') . '.';
        }

        // Pending status
        if ($job->dispatch_mode === PrinterJob::DISPATCH_SPOT_PULL) {
            if ($diagnostics && ! empty($diagnostics['browser_auto_print'])) {
                return 'Queued for Browser Print Fallback — switch to Smart Auto-Print + Silent Print Connector for zero-popup printing.';
            }

            if ($diagnostics && ! empty($diagnostics['uses_windows_agent']) && empty($diagnostics['agent_online'])) {
                $seenNote = ! empty($diagnostics['agent_last_seen'])
                    ? 'last seen ' . $diagnostics['agent_last_seen']
                    : 'never connected';

                return 'Waiting for Silent Print Connector (' . $seenNote . '). Run Install-and-Start-Printer.bat once on the stall PC to auto-print silently.';
            }

            return 'Queued for ' . ($job->printer_name ?: 'POS-80C') . ' — Silent Print Connector will print automatically within ~1s.';
        }

        return 'Queued on server for ' . ($job->printer_name ?: 'POS-80C') . '.';
    }
}
