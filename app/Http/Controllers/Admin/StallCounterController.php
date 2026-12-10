<?php

namespace App\Http\Controllers\Admin;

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
use App\Support\ResolvesEventScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class StallCounterController extends Controller
{
    use ResolvesEventScope;

    public function __construct(
        private readonly ThermalPrinterService $printerService,
        private readonly AnalyticsService $analytics,
        private readonly SettingService $settings
    ) {
    }

    public function index(Request $request): View
    {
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
        $usesBrowserAutoPrint = $printerConfig ? $this->printerService->isBrowserAutoPrintDriver($printerConfig['driver']) : false;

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
            'stallPrintAgentKey' => $currentEvent ? $this->settings->ensureStallPrintAgentKey() : null,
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

        return redirect()->route('admin.stall.counter', ['event_id' => $eventId])
            ->with('success', 'Switched active event workspace.');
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

        $todayTokens = Token::query()
            ->with(['order.items'])
            ->where('event_id', $eventId)
            ->whereDate('token_date', today())
            ->latest('issued_at')
            ->get()
            ->map(fn (Token $t) => $this->serializeToken($t));

        $printerJobs = PrinterJob::query()
            ->with(['token', 'order'])
            ->where('event_id', $eventId)
            ->latest('updated_at')
            ->limit(15)
            ->get()
            ->map(fn (PrinterJob $job) => [
                'id' => $job->id,
                'token_id' => $job->token_id,
                'token_number' => $job->token?->token_number,
                'order_number' => $job->order?->order_number,
                'customer_name' => $job->order?->customer_name,
                'job_type' => $job->job_type,
                'dispatch_mode' => $job->dispatch_mode,
                'status' => $job->status,
                'error_message' => $job->error_message,
                'attempts' => $job->attempts,
                'created_at' => $job->created_at?->format('h:i:s A'),
                'printed_at' => $job->printed_at?->format('h:i:s A'),
                'receipt_url' => $job->token_id
                    ? route('admin.tokens.receipt', ['token' => $job->token_id, 'autoprint' => 1, 'reprint' => $job->job_type === PrinterJob::TYPE_REPRINT_TOKEN ? 1 : 0])
                    : ($job->order_id ? route('admin.orders.receipt.preview', $job->order_id) : null),
                'ack_url' => route('admin.stall.print-jobs.ack', $job),
                'retry_url' => route('admin.stall.print-jobs.retry', $job),
            ]);

        $pendingPrints = PrinterJob::query()
            ->where('event_id', $eventId)
            ->where('dispatch_mode', PrinterJob::DISPATCH_SPOT_PULL)
            ->whereIn('status', [PrinterJob::STATUS_PENDING, PrinterJob::STATUS_PRINTING])
            ->where('updated_at', '>=', now()->subHours(24))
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
            'counts' => [
                'total_today' => $todayTokens->count(),
                'paid_today' => $todayTokens->where('payment_status', Payment::STATUS_SUCCESS)->count(),
                'printed_today' => $todayTokens->filter(fn (array $t) => (int) $t['printed_count'] > 0)->count(),
                'pending_prints' => $pendingPrints,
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
        ]);

        $updated = DB::transaction(function () use ($printerJob, $validated): PrinterJob {
            $locked = PrinterJob::query()->whereKey($printerJob->id)->lockForUpdate()->firstOrFail();
            $wasSuccess = $locked->status === PrinterJob::STATUS_SUCCESS;

            if ($validated['status'] === 'success') {
                $locked->update([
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

        return [
            'id' => $t->id,
            'token_number' => $t->token_number,
            'sequence_number' => $t->sequence_number,
            'payment_status' => $order?->payment_status,
            'payment_status_label' => $order ? $order->paymentStatusLabel() : 'Unknown',
            'payment_badge_class' => $order ? $order->paymentStatusBadgeClass() : 'badge-soft-secondary',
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
}
