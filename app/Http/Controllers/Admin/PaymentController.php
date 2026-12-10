<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Services\RazorpayService;
use App\Support\ResolvesEventScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

class PaymentController extends Controller
{
    use ResolvesEventScope;

    public function __construct(private readonly RazorpayService $razorpayService)
    {
    }

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search', ''));
        $status = (string) $request->query('status', '');
        $dateFrom = (string) $request->query('date_from', '');
        $dateTo = (string) $request->query('date_to', '');
        $eventId = $this->resolveEventFilterString($request);

        $payments = Payment::query()
            ->with(['order.event', 'order.token', 'token'])
            ->when($eventId === 'general', fn ($q) => $q->whereHas('order', fn ($oq) => $oq->whereNull('event_id')))
            ->when(ctype_digit($eventId), fn ($q) => $q->whereHas('order', fn ($oq) => $oq->where('event_id', (int) $eventId)))
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($sub) use ($search): void {
                    $sub->where('razorpay_order_id', 'like', "%{$search}%")
                        ->orWhere('razorpay_payment_id', 'like', "%{$search}%")
                        ->orWhere('token_number', 'like', "%{$search}%")
                        ->orWhere('acquirer_rrn', 'like', "%{$search}%")
                        ->orWhereHas('order', function ($q) use ($search): void {
                            $q->where('order_number', 'like', "%{$search}%")
                                ->orWhere('customer_name', 'like', "%{$search}%");
                        });
                });
            })
            ->when(array_key_exists($status, Payment::STATUSES), fn ($q) => $q->where('status', $status))
            ->when($dateFrom !== '', fn ($q) => $q->whereDate('created_at', '>=', $dateFrom))
            ->when($dateTo !== '', fn ($q) => $q->whereDate('created_at', '<=', $dateTo))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        $events = $this->availableEventsForCurrentUser(false);
        $isStallHandler = $this->isStallHandler();

        return view('admin.payments.index', compact('payments', 'events', 'eventId', 'isStallHandler', 'search', 'status', 'dateFrom', 'dateTo'));
    }

    public function show(Payment $payment): View
    {
        $payment->load(['order.items', 'order.token', 'order.event', 'token', 'logs']);
        $this->authorizeResourceEvent($payment->order?->event_id);

        return view('admin.payments.show', compact('payment'));
    }

    public function syncFromGateway(Request $request, Payment $payment): RedirectResponse
    {
        $payment->loadMissing('order');
        $this->authorizeResourceEvent($payment->order?->event_id);

        if (! $payment->razorpay_payment_id && ! $payment->razorpay_order_id) {
            return back()->with('error', 'No Razorpay Order ID or Payment ID exists on this transaction to verify.');
        }

        try {
            $details = null;

            if ($payment->razorpay_payment_id) {
                $details = $this->razorpayService->fetchGatewayPayment(
                    $payment->razorpay_payment_id,
                    $payment,
                    'admin_sync',
                    $request->ip()
                );
            } elseif ($payment->razorpay_order_id) {
                $attempts = $this->razorpayService->fetchGatewayOrderPayments(
                    $payment->razorpay_order_id,
                    $payment,
                    'admin_sync',
                    $request->ip()
                );

                $details = collect($attempts)->firstWhere('status', 'captured')
                    ?? collect($attempts)->firstWhere('status', 'authorized')
                    ?? collect($attempts)->last();
            }

            if (! is_array($details) || empty($details['id'])) {
                return back()->with('warning', 'No payment attempt found at Razorpay for this order yet.');
            }

            if (($details['order_id'] ?? null) !== $payment->razorpay_order_id) {
                return back()->with('error', 'Gateway payment does not match this Razorpay order ID.');
            }

            if (($details['status'] ?? null) === 'authorized' && $payment->order) {
                $expectedPaise = (int) round((float) $payment->order->total_amount * 100);
                $details = $this->razorpayService->captureGatewayPayment(
                    $details['id'],
                    $expectedPaise,
                    strtoupper((string) ($payment->currency ?: 'INR')),
                    $payment,
                    'admin_sync',
                    $request->ip()
                );
            }

            if (($details['status'] ?? null) === 'captured') {
                $this->razorpayService->processVerifiedPayment(
                    $payment->razorpay_order_id,
                    $details['id'],
                    null,
                    $details,
                    null,
                    'admin_sync',
                    $request->ip()
                );

                return back()->with('success', 'Payment verified with Razorpay and token issued.');
            }

            if (($details['status'] ?? null) === 'failed') {
                $this->razorpayService->markPaymentFailed(
                    $payment->razorpay_order_id,
                    $details['id'],
                    $details['error_description'] ?? 'Gateway reported failed payment.',
                    null,
                    $details,
                    'admin_sync',
                    $request->ip()
                );

                return back()->with('warning', 'Gateway payment failed: ' . ($details['error_description'] ?? 'Failed'));
            }

            return back()->with('warning', 'Gateway payment status is currently: ' . ($details['status'] ?? 'unknown'));
        } catch (Throwable $e) {
            return back()->with('error', 'Gateway verification failed: ' . $e->getMessage());
        }
    }

    public function refund(Request $request, Payment $payment): RedirectResponse
    {
        if ($this->isStallHandler()) {
            abort(403, 'Only administrators can issue refunds.');
        }

        if ($payment->status !== Payment::STATUS_SUCCESS) {
            return back()->with('error', 'Only successful payments can be refunded.');
        }

        $validated = $request->validate([
            'refund_amount' => ['required', 'numeric', 'min:0.01', 'max:' . $payment->amount],
            'refund_id' => ['nullable', 'string', 'max:100'],
        ]);

        try {
            $this->razorpayService->initiateGatewayRefund(
                $payment,
                (float) $validated['refund_amount'],
                ! empty($validated['refund_id']) ? $validated['refund_id'] : null,
                $request->ip()
            );

            return back()->with('success', 'Refund processed with Razorpay and order status updated.');
        } catch (Throwable $e) {
            return back()->with('error', 'Refund failed: ' . $e->getMessage());
        }
    }
}
