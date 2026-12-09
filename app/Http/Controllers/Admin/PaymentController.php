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
            ->with(['order.event'])
            ->when($eventId === 'general', fn ($q) => $q->whereHas('order', fn ($oq) => $oq->whereNull('event_id')))
            ->when(ctype_digit($eventId), fn ($q) => $q->whereHas('order', fn ($oq) => $oq->where('event_id', (int) $eventId)))
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($sub) use ($search): void {
                    $sub->where('razorpay_order_id', 'like', "%{$search}%")
                        ->orWhere('razorpay_payment_id', 'like', "%{$search}%")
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
        $payment->load(['order.items', 'order.token', 'order.event']);
        $this->authorizeResourceEvent($payment->order?->event_id);

        return view('admin.payments.show', compact('payment'));
    }

    public function syncFromGateway(Payment $payment): RedirectResponse
    {
        $payment->loadMissing('order');
        $this->authorizeResourceEvent($payment->order?->event_id);
        if (! $payment->razorpay_payment_id) {
            return back()->with('error', 'No Razorpay Payment ID exists on this transaction to verify.');
        }

        try {
            $details = $this->razorpayService->fetchGatewayPayment($payment->razorpay_payment_id);
            if (($details['order_id'] ?? null) !== $payment->razorpay_order_id) {
                return back()->with('error', 'Gateway payment does not match this Razorpay order ID.');
            }

            if (($details['status'] ?? null) === 'captured') {
                $this->razorpayService->processVerifiedPayment(
                    $payment->razorpay_order_id,
                    $payment->razorpay_payment_id,
                    null,
                    $details
                );

                return back()->with('success', 'Payment verified and reconciled with Razorpay.');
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

        $this->razorpayService->recordRefund(
            $payment,
            (float) $validated['refund_amount'],
            $validated['refund_id'] ?? ('rfnd_manual_' . $payment->id)
        );

        return back()->with('success', 'Refund recorded and order status updated.');
    }
}
