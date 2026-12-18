<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\PrinterJob;
use App\Models\Token;
use App\Services\SettingService;
use App\Services\ThermalPrinterService;
use App\Support\ResolvesEventScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class TokenController extends Controller
{
    use ResolvesEventScope;

    public function __construct(
        private readonly ThermalPrinterService $printerService,
        private readonly SettingService $settings
    ) {
    }

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search', ''));
        $paymentStatus = (string) $request->query('payment_status', '');
        $date = (string) $request->query('date', '');
        $eventId = $this->resolveEventFilterString($request);

        $tokens = Token::query()
            ->with(['order', 'event'])
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($sub) use ($search): void {
                    $sub->where('token_number', 'like', "%{$search}%")
                        ->orWhereHas('event', function ($eq) use ($search): void {
                            $eq->where('name', 'like', "%{$search}%")
                                ->orWhere('code', 'like', "%{$search}%");
                        })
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
            ->when($eventId === 'general', fn ($q) => $q->whereNull('event_id'))
            ->when(ctype_digit($eventId), fn ($q) => $q->where('event_id', (int) $eventId))
            ->latest('issued_at')
            ->paginate(15)
            ->withQueryString();

        $events = $this->filterEventsForCurrentUser($request);
        $isStallHandler = $this->isStallHandler();

        return view('admin.tokens.index', compact('tokens', 'events', 'isStallHandler', 'search', 'paymentStatus', 'date', 'eventId'));
    }

    public function orderManagement(Request $request): View
    {
        $payload = $this->buildOrderManagementPayload($request, 'pending');
        $events = $this->filterEventsForCurrentUser($request);
        $isStallHandler = $this->isStallHandler();

        return view('admin.tokens.order-management', array_merge($payload, [
            'events' => $events,
            'isStallHandler' => $isStallHandler,
        ]));
    }

    public function orderManagementFeed(Request $request): JsonResponse
    {
        $payload = $this->buildOrderManagementPayload($request, 'all');

        return response()->json([
            'tokens' => $payload['cards'],
            'counts' => $payload['counts'],
            'refreshed_at' => now()->format('h:i:s A'),
        ]);
    }

    public function show(Request $request, Token $token): JsonResponse|RedirectResponse
    {
        $this->authorizeResourceEvent($token->event_id);
        $token->load(['order.items', 'event']);

        if ($request->expectsJson() || $request->ajax()) {
            $order = $token->order;
            $printerConfig = $order ? $this->printerService->resolvePrinterConfig($order) : ['paper_width' => 80];
            $paperWidth = (int) ($printerConfig['paper_width'] ?? 80) <= 58 ? 58 : 80;

            return response()->json([
                'id' => $token->id,
                'token_number' => $token->token_number,
                'issued_at' => $token->issued_at?->format('d M Y, h:i A'),
                'currency' => (string) $this->settings->get('currency_symbol', '₹'),
                'shop_name' => (string) $this->settings->get('shop_name', 'SpotPOS Cafe & Bistro'),
                'logo_url' => $this->printerService->shouldPrintTokenLogo() ? $this->printerService->getTokenLogoUrl() : null,
                'branding_image_url' => $this->printerService->getPersonalBrandingImageUrl(),
                'paper_width' => $paperWidth,
                'is_reprint' => ($token->printed_count ?? 0) > 0,
                'receipt_url' => route('admin.tokens.receipt', $token),
                'event' => $token->event ? [
                    'name' => $token->event->name,
                    'code' => $token->event->code,
                    'place' => $token->event->place,
                    'url' => route('admin.events.orders', $token->event),
                ] : null,
                'order' => $order ? [
                    'order_number' => $order->order_number,
                    'url' => route('admin.orders.show', $order),
                    'customer_name' => $order->customer_name,
                    'customer_mobile' => $order->customer_mobile,
                    'payment_status' => $order->payment_status,
                    'payment_status_label' => $order->paymentStatusLabel(),
                    'payment_badge_class' => $order->paymentStatusBadgeClass(),
                    'total_products' => (int) $order->total_products,
                    'subtotal' => number_format($order->netSubtotal(), 2),
                    'gst_amount' => number_format((float) $order->gst_amount, 2),
                    'total_amount' => number_format((float) $order->total_amount, 2),
                    'notes' => $order->notes,
                    'items' => $order->items->map(fn ($item) => [
                        'name' => $item->product_name,
                        'qty' => (int) $item->quantity,
                        'line_subtotal' => number_format($item->amountWithoutGst(), 2),
                        'line_total' => number_format((float) $item->line_total, 2),
                    ])->values()->all(),
                ] : null,
            ]);
        }

        return redirect()->route('admin.tokens.index');
    }

    public function updateStatus(Request $request, Token $token): RedirectResponse
    {
        $this->authorizeResourceEvent($token->event_id);
        $validated = $request->validate([
            'status' => ['required', Rule::in(array_keys(Token::STATUSES))],
        ]);

        $token->update(['status' => $validated['status']]);

        return back()->with('success', "Token {$token->token_number} status updated.");
    }

    public function updateDeliveryStatus(Request $request, Token $token): JsonResponse|RedirectResponse
    {
        $this->authorizeResourceEvent($token->event_id);

        $validated = $request->validate([
            'delivery_status' => ['required', Rule::in(['pending', 'hold', 'cancelled', 'delivered'])],
        ]);

        $targetDelivery = $validated['delivery_status'];

        $updatedToken = DB::transaction(function () use ($token, $targetDelivery): Token {
            $lockedToken = Token::query()
                ->with(['order.items', 'event'])
                ->whereKey($token->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedToken->status === Token::STATUS_CANCELLED) {
                throw ValidationException::withMessages([
                    'delivery_status' => 'Cancelled tokens cannot be updated.',
                ]);
            }

            if ($lockedToken->status === Token::STATUS_COMPLETED && in_array($targetDelivery, ['hold', 'cancelled'], true)) {
                throw ValidationException::withMessages([
                    'delivery_status' => 'Delivered tokens cannot be moved to Hold or Cancelled directly.',
                ]);
            }

            $order = $lockedToken->order;
            if ($order) {
                $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

                if (in_array($lockedOrder->order_status, [Order::STATUS_CANCELLED, Order::STATUS_REFUNDED], true)) {
                    throw ValidationException::withMessages([
                        'delivery_status' => 'Cancelled or refunded orders cannot be updated.',
                    ]);
                }

                if ($targetDelivery === 'delivered') {
                    if (! $lockedOrder->isPaid()) {
                        throw ValidationException::withMessages([
                            'delivery_status' => 'Unpaid orders cannot be marked as Delivered.',
                        ]);
                    }

                    $lockedOrder->update([
                        'order_status' => Order::STATUS_COMPLETED,
                        'completed_at' => $lockedOrder->completed_at ?? now(),
                    ]);
                } elseif ($targetDelivery === 'cancelled') {
                    $lockedOrder->update([
                        'order_status' => Order::STATUS_CANCELLED,
                        'completed_at' => null,
                    ]);
                } elseif ($targetDelivery === 'pending' && $lockedOrder->order_status === Order::STATUS_COMPLETED) {
                    $lockedOrder->update([
                        'order_status' => Order::STATUS_ORDER_RECEIVED,
                        'completed_at' => null,
                    ]);
                }
            }

            $nextTokenStatus = match ($targetDelivery) {
                'delivered' => Token::STATUS_COMPLETED,
                'hold' => Token::STATUS_HOLD,
                'cancelled' => Token::STATUS_CANCELLED,
                default => Token::STATUS_ACTIVE,
            };

            $lockedToken->update([
                'status' => $nextTokenStatus,
            ]);

            return $lockedToken->fresh(['order.items', 'event']);
        });

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => "Token {$updatedToken->token_number} marked as {$updatedToken->deliveryStatusLabel()}.",
                'token' => $this->serializeOrderCard($updatedToken),
            ]);
        }

        return back()->with('success', "Token {$updatedToken->token_number} marked as {$updatedToken->deliveryStatusLabel()}.");
    }

    public function print(Request $request, Token $token): JsonResponse|RedirectResponse
    {
        $this->authorizeResourceEvent($token->event_id);
        $isReprint = $token->printed_count > 0;
        $job = $this->printerService->printTokenReceipt($token->order, $token, $isReprint, auth()->id());

        if ($request->expectsJson()) {
            $statusCode = $job->status === PrinterJob::STATUS_FAILED ? 422 : 200;
            $token->loadMissing('order.event');
            $browserPrint = $this->printerService->shouldUseBrowserAutoPrint($token->order?->event);

            return response()->json([
                'status' => $job->status,
                'job_id' => $job->id,
                'printer_name' => $job->printer_name,
                'browser_auto_print' => $browserPrint,
                'receipt_url' => route('admin.tokens.receipt', ['token' => $token->id, 'reprint' => $isReprint ? 1 : 0]),
                'ack_url' => route('admin.stall.print-jobs.ack', $job),
                'message' => match ($job->status) {
                    PrinterJob::STATUS_FAILED => 'Thermal print failed: ' . $job->error_message,
                    PrinterJob::STATUS_PENDING => $browserPrint
                        ? "Token {$token->token_number} queued — opening browser print..."
                        : "Token {$token->token_number} queued for Silent Print Connector ({$job->printer_name}).",
                    default => "Token {$token->token_number} printed directly to {$job->printer_name}.",
                },
            ], $statusCode);
        }

        if ($job->status === PrinterJob::STATUS_FAILED) {
            return back()->with('warning', 'Thermal print failed: ' . $job->error_message);
        }

        if ($job->status === PrinterJob::STATUS_PENDING) {
            return back()->with('success', "Token {$token->token_number} queued for Spot Counter auto-print.");
        }

        return back()->with('success', "Token {$token->token_number} printed directly to {$job->printer_name}.");
    }

    public function previewReceipt(Token $token): View
    {
        $this->authorizeResourceEvent($token->event_id);
        $token->load(['order.items', 'order.latestPayment', 'event']);

        return view('admin.tokens.receipt', [
            'token' => $token,
            'order' => $token->order,
            'shopName' => $this->settings->get('shop_name', 'SpotPOS Cafe & Bistro'),
            'tokenLogoSrc' => $this->printerService->shouldPrintTokenLogo() ? $this->printerService->getTokenLogoUrl() : null,
            'personalBrandingSrc' => $this->printerService->getPersonalBrandingImageUrl(),
            'shopAddress' => $this->settings->get('shop_address', ''),
            'shopPhone' => $this->settings->get('shop_contact_number', ''),
            'currencySymbol' => $this->settings->get('currency_symbol', '₹'),
            'printerConfig' => $this->printerService->resolvePrinterConfig($token->order),
        ]);
    }

    /**
     * Build filtered token cards and summary counts for the Token Order Management board.
     *
     * @return array<string, mixed>
     */
    private function buildOrderManagementPayload(Request $request, string $defaultStatus = 'pending'): array
    {
        $search = trim((string) $request->query('search', ''));
        $date = trim((string) $request->query('date', ''));
        $statusFilter = strtolower(trim((string) $request->query('status', $defaultStatus)));
        if (! in_array($statusFilter, ['pending', 'hold', 'cancelled', 'delivered', 'all'], true)) {
            $statusFilter = $defaultStatus;
        }

        $eventId = $this->resolveEventFilterString($request);

        $baseQuery = Token::query()
            ->whereHas('order', function (Builder $oq): void {
                $oq->where('order_status', '!=', Order::STATUS_REFUNDED);
            })
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $sub) use ($search): void {
                    $sub->where('token_number', 'like', "%{$search}%")
                        ->orWhereHas('order', function (Builder $q) use ($search): void {
                            $q->where('order_number', 'like', "%{$search}%")
                                ->orWhere('customer_name', 'like', "%{$search}%")
                                ->orWhere('customer_mobile', 'like', "%{$search}%");
                        });
                });
            })
            ->when($date !== '', fn (Builder $q) => $q->whereDate('token_date', $date))
            ->when($eventId === 'general', fn (Builder $q) => $q->whereNull('event_id'))
            ->when(ctype_digit($eventId), fn (Builder $q) => $q->where('event_id', (int) $eventId));

        $pendingCount = (clone $baseQuery)->whereIn('status', Token::PENDING_STATUSES)->count();
        $holdCount = (clone $baseQuery)->where('status', Token::STATUS_HOLD)->count();
        $cancelledCount = (clone $baseQuery)->where('status', Token::STATUS_CANCELLED)->count();
        $deliveredCount = (clone $baseQuery)->where('status', Token::STATUS_COMPLETED)->count();
        $allCount = $pendingCount + $holdCount + $cancelledCount + $deliveredCount;

        $tokens = (clone $baseQuery)
            ->with(['order.items', 'event'])
            ->when($statusFilter === 'pending', fn (Builder $q) => $q->whereIn('status', Token::PENDING_STATUSES))
            ->when($statusFilter === 'hold', fn (Builder $q) => $q->where('status', Token::STATUS_HOLD))
            ->when($statusFilter === 'cancelled', fn (Builder $q) => $q->where('status', Token::STATUS_CANCELLED))
            ->when($statusFilter === 'delivered', fn (Builder $q) => $q->where('status', Token::STATUS_COMPLETED))
            ->orderByRaw(
                'CASE WHEN status IN (?, ?, ?) THEN 0 WHEN status = ? THEN 1 WHEN status = ? THEN 2 WHEN status = ? THEN 3 ELSE 4 END ASC',
                [
                    Token::STATUS_ACTIVE,
                    Token::STATUS_PREPARING,
                    Token::STATUS_READY,
                    Token::STATUS_HOLD,
                    Token::STATUS_COMPLETED,
                    Token::STATUS_CANCELLED,
                ]
            )
            ->orderByDesc('issued_at')
            ->limit(200)
            ->get();

        $cards = $tokens->map(fn (Token $token): array => $this->serializeOrderCard($token))->values()->all();

        return [
            'cards' => $cards,
            'counts' => [
                'pending' => $pendingCount,
                'hold' => $holdCount,
                'cancelled' => $cancelledCount,
                'delivered' => $deliveredCount,
                'all' => $allCount,
            ],
            'search' => $search,
            'date' => $date,
            'statusFilter' => $statusFilter,
            'eventId' => $eventId,
        ];
    }

    /**
     * Serialize a single token into a card payload for the Order Management view.
     *
     * @return array<string, mixed>
     */
    private function serializeOrderCard(Token $token): array
    {
        $order = $token->order;

        return [
            'id' => $token->id,
            'token_number' => $token->token_number,
            'delivery_status' => $token->deliveryStatus(),
            'delivery_status_label' => $token->deliveryStatusLabel(),
            'is_delivered' => $token->isDelivered(),
            'is_hold' => $token->isOnHold(),
            'is_cancelled' => $token->isCancelled(),
            'issued_at' => $token->issued_at?->format('d M Y, h:i A') ?? '',
            'issued_at_human' => $token->issued_at?->diffForHumans() ?? '',
            'customer_name' => $order?->customer_name ?: 'Walk-in Customer',
            'customer_mobile' => $order?->customer_mobile ?: '—',
            'order_number' => $order?->order_number ?: '—',
            'event_name' => $token->event?->name ?? 'General',
            'event_code' => $token->event?->code ?? '',
            'items' => $order?->items?->map(fn ($item): array => [
                'name' => $item->product_name,
                'qty' => (int) $item->quantity,
            ])->values()->all() ?? [],
            'update_url' => route('admin.tokens.delivery-status', $token),
            'show_url' => route('admin.tokens.show', $token),
        ];
    }
}
