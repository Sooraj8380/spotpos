@extends('shop.layout')

@section('title', 'Order ' . $order->order_number . ' - Token')

@php
    $eventQuery = $eventCode !== '' ? ['event' => $eventCode] : ($order->event ? ['event' => $order->event->code] : []);
    $menuUrl = route('shop.index', $eventQuery);
    $tokenNumber = $order->token_number ?? $order->token?->token_number;
@endphp

@section('content')
<div class="shop-shell">
    <div class="shop-scroll-area">
    <header class="wise-topbar">
        <div class="d-flex align-items-center justify-content-between gap-2">
            <div class="d-flex align-items-center gap-2 min-w-0">
                <a href="{{ $menuUrl }}" class="btn btn-light border rounded-pill px-3 py-1 fw-semibold flex-shrink-0" style="font-size: 0.85rem;">
                    <i class="bi bi-arrow-left me-1"></i>Menu
                </a>
                <div class="min-w-0">
                    <h1 class="h6 fw-bold mb-0 text-truncate">{{ $order->order_number }}</h1>
                    <div class="text-secondary text-truncate" style="font-size: 0.74rem;">
                        {{ $order->event ? $order->event->name . ' (' . $order->event->place . ')' : $shop['name'] }}
                    </div>
                </div>
            </div>
        </div>
    </header>

    <div class="p-3 p-md-4">
        @if ($isNewOrder)
            <div class="alert alert-success border-0 rounded-4 shadow-sm mb-3 small fw-medium">
                <i class="bi bi-check-circle-fill me-1"></i>
                Payment confirmed! Show your token number below at the counter.
            </div>
        @endif

        <div class="row g-3 g-lg-4">
            <div class="col-lg-6 d-flex flex-column gap-3">
                {{-- Token Number Hero Card --}}
        <section class="token-hero-card" id="tokenHeroCard">
            @if ($tokenNumber)
                <div class="text-uppercase fw-bold opacity-75" style="font-size: 0.75rem; letter-spacing: 0.1em;">
                    Your Collection Token
                </div>
                <div class="token-number-badge tabular-nums" id="heroTokenNumber">
                    {{ $tokenNumber }}
                </div>
                <div class="fw-semibold mt-1" style="font-size: 0.95rem;" id="heroOrderStatusLabel">
                    {{ $order->paymentStatusLabel() }}
                </div>
                <div class="opacity-75 mt-1" style="font-size: 0.78rem;">
                    Show your token number at the counter to collect your order
                </div>
            @else
                <div class="text-uppercase fw-bold opacity-75" style="font-size: 0.75rem; letter-spacing: 0.08em;">
                    Payment Status
                </div>
                <div class="h4 fw-bold my-2" id="heroOrderStatusLabel">{{ $order->paymentStatusLabel() }}</div>
                <div class="opacity-75 small">
                    Token number is generated immediately once payment is verified.
                </div>
            @endif
        </section>

        {{-- Payment Summary Card --}}
        <section class="wise-card">
            <div class="d-flex align-items-center justify-content-between mb-2">
                <h2 class="h6 fw-bold mb-0">Payment Details</h2>
                <span class="badge bg-light text-secondary border" style="font-size: 0.7rem;" id="liveSyncBadge">
                    @if (in_array($order->payment_status, [\App\Models\Payment::STATUS_SUCCESS, \App\Models\Payment::STATUS_FAILED, \App\Models\Payment::STATUS_REFUNDED], true))
                        <i class="bi bi-check2-circle me-1"></i>Verified
                    @else
                        <i class="bi bi-arrow-repeat me-1"></i>Checking...
                    @endif
                </span>
            </div>
            <div class="d-flex align-items-center gap-2 small mb-2">
                @if ($order->payment_status === \App\Models\Payment::STATUS_SUCCESS)
                    <i class="bi bi-check-circle-fill text-success fs-5"></i>
                    <span class="fw-semibold text-success">Payment Successful</span>
                @elseif ($order->payment_status === \App\Models\Payment::STATUS_FAILED)
                    <i class="bi bi-x-circle-fill text-danger fs-5"></i>
                    <span class="fw-semibold text-danger">Payment Failed</span>
                @elseif ($order->payment_status === \App\Models\Payment::STATUS_REFUNDED)
                    <i class="bi bi-arrow-counterclockwise text-secondary fs-5"></i>
                    <span class="fw-semibold text-secondary">Refunded</span>
                @else
                    <i class="bi bi-hourglass-split text-warning fs-5"></i>
                    <span class="fw-semibold text-warning-emphasis">Payment Pending</span>
                @endif
            </div>
            @if ($order->latestPayment)
                @php($lp = $order->latestPayment)
                <div class="border-top pt-2 mt-2 row g-2 small">
                    <div class="col-6">
                        <div class="text-secondary" style="font-size: 0.72rem;">Method</div>
                        <div class="fw-semibold">{{ $lp->methodSummary() }}</div>
                    </div>
                    <div class="col-6">
                        <div class="text-secondary" style="font-size: 0.72rem;">Gateway Mode</div>
                        <div class="fw-semibold text-uppercase">{{ $lp->gateway_mode ?? 'test' }}</div>
                    </div>
                    @if ($lp->razorpay_payment_id)
                        <div class="col-12">
                            <div class="text-secondary" style="font-size: 0.72rem;">Razorpay Payment ID</div>
                            <div class="font-monospace fw-semibold" style="font-size: 0.78rem;">{{ $lp->razorpay_payment_id }}</div>
                        </div>
                    @endif
                    @if ($lp->razorpay_order_id)
                        <div class="col-12">
                            <div class="text-secondary" style="font-size: 0.72rem;">Razorpay Order ID</div>
                            <div class="font-monospace text-secondary" style="font-size: 0.75rem;">{{ $lp->razorpay_order_id }}</div>
                        </div>
                    @endif
                    @if ($lp->acquirer_rrn || $lp->acquirer_upi_txn_id)
                        <div class="col-6">
                            <div class="text-secondary" style="font-size: 0.72rem;">Bank / UPI Ref</div>
                            <div class="font-monospace" style="font-size: 0.76rem;">{{ $lp->acquirer_rrn ?? $lp->acquirer_upi_txn_id }}</div>
                        </div>
                    @endif
                    @if ($lp->verified_at)
                        <div class="col-6">
                            <div class="text-secondary" style="font-size: 0.72rem;">Verified At</div>
                            <div>{{ $lp->verified_at->format('d M Y, h:i A') }}</div>
                        </div>
                    @endif
                    @if ($lp->failure_reason)
                        <div class="col-12">
                            <div class="text-danger small">{{ $lp->failure_reason }}</div>
                        </div>
                    @endif
                </div>
            @endif
        </section>
            </div>

            <div class="col-lg-6">
                {{-- Itemized Receipt --}}
        <section class="wise-card">
            <h2 class="h6 fw-bold mb-3">Products Under This Order ({{ $order->total_products }})</h2>

            <div class="row g-2 small mb-3 pb-3 border-bottom">
                <div class="col-6">
                    <div class="text-secondary" style="font-size: 0.74rem;">Customer</div>
                    <div class="fw-semibold">{{ $order->customer_name }}</div>
                </div>
                <div class="col-6">
                    <div class="text-secondary" style="font-size: 0.74rem;">Phone</div>
                    <div class="fw-semibold tabular-nums">{{ $order->customer_mobile }}</div>
                </div>
                <div class="col-6">
                    <div class="text-secondary" style="font-size: 0.74rem;">Ordered At</div>
                    <div class="fw-semibold">{{ $order->ordered_at?->format('d M Y, h:i A') }}</div>
                </div>
                <div class="col-6">
                    <div class="text-secondary" style="font-size: 0.74rem;">Payment</div>
                    <div class="fw-semibold">{{ $order->paymentStatusLabel() }}
                        @if ($order->latestPayment?->razorpay_payment_id)
                            <span class="text-secondary d-block" style="font-size: 0.7rem;">{{ $order->latestPayment->razorpay_payment_id }}</span>
                        @endif
                    </div>
                </div>
            </div>

            <div class="d-flex flex-column gap-2 mb-3">
                @foreach ($order->items as $item)
                    <div class="d-flex justify-content-between align-items-start gap-2 small pb-2 border-bottom">
                        <div>
                            <div class="fw-semibold">{{ $item->product_name }}</div>
                            <div class="text-secondary tabular-nums" style="font-size: 0.75rem;">
                                Qty: {{ $item->quantity }} &times; {{ $shop['currency'] }}{{ number_format((float) $item->unit_price, 2) }}
                                @if ((float) $item->discount_percentage > 0)
                                    • -{{ rtrim(rtrim(number_format((float) $item->discount_percentage, 2), '0'), '.') }}%
                                @endif
                                @if ((float) $item->gst_percentage > 0)
                                    • +{{ rtrim(rtrim(number_format((float) $item->gst_percentage, 2), '0'), '.') }}% GST
                                @endif
                            </div>
                        </div>
                        <span class="fw-bold tabular-nums flex-shrink-0">
                            {{ $shop['currency'] }}{{ number_format((float) $item->line_total, 2) }}
                        </span>
                    </div>
                @endforeach
            </div>

            <div class="border-top pt-2 d-flex flex-column gap-1 small">
                <div class="d-flex justify-content-between text-secondary">
                    <span>Subtotal</span>
                    <span class="tabular-nums">{{ $shop['currency'] }}{{ number_format((float) $order->subtotal, 2) }}</span>
                </div>
                @if ((float) $order->discount_amount > 0)
                    <div class="d-flex justify-content-between text-success">
                        <span>Discount</span>
                        <span class="tabular-nums">-{{ $shop['currency'] }}{{ number_format((float) $order->discount_amount, 2) }}</span>
                    </div>
                @endif
                @if ((float) $order->gst_amount > 0)
                    <div class="d-flex justify-content-between text-secondary">
                        <span>GST</span>
                        <span class="tabular-nums">{{ $shop['currency'] }}{{ number_format((float) $order->gst_amount, 2) }}</span>
                    </div>
                @endif
                <div class="d-flex justify-content-between fw-bold fs-6 pt-1 mt-1 border-top">
                    <span>Total Paid</span>
                    <span class="tabular-nums">{{ $shop['currency'] }}{{ number_format((float) $order->total_amount, 2) }}</span>
                </div>
            </div>
        </section>
            </div>
        </div>
    </div>
    </div>

    <div class="shop-bottom-cart-wrap d-flex justify-content-center">
        <a href="{{ $menuUrl }}" class="shop-reorder-btn">
            <i class="bi bi-plus-circle-fill shop-reorder-btn-icon"></i>
            <span>Place Another Order</span>
            <i class="bi bi-arrow-right opacity-75"></i>
        </a>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const ORDER_NUMBER = @json($order->order_number);
    const TRACKING_TOKEN = @json($trackingToken);
    const EVENT_CODE = @json($eventCode ?: ($order->event?->code ?? ''));
    const STATUS_URL = @json(url('/api/v1/orders/' . $order->order_number)) + '?token=' + encodeURIComponent(TRACKING_TOKEN);

    const PAYMENT_TEXT = {
        pending: 'Payment Pending',
        success: 'Payment Successful',
        failed: 'Payment Failed',
        refunded: 'Refunded',
    };

    let currentPaymentStatus = @json($order->payment_status);
    if (['success', 'failed', 'refunded'].includes(currentPaymentStatus)) {
        return;
    }

    async function pollStatus() {
        try {
            const res = await fetch(STATUS_URL, { headers: { 'Accept': 'application/json' } });
            if (!res.ok) {
                return;
            }
            const json = await res.json();
            const order = json.data;
            if (!order) {
                return;
            }

            if (order.token_number) {
                const tokenEl = document.getElementById('heroTokenNumber');
                if (tokenEl) {
                    tokenEl.textContent = order.token_number;
                }
            }

            const statusLabel = document.getElementById('heroOrderStatusLabel');
            if (statusLabel) {
                statusLabel.textContent = PAYMENT_TEXT[order.payment_status] || order.payment_status;
            }

            if (['success', 'failed', 'refunded'].includes(order.payment_status)) {
                clearInterval(timer);
                window.location.reload();
            }
        } catch (e) {
            // Silent retry on next poll
        }
    }

    const timer = setInterval(pollStatus, 8000);
});
</script>
@endpush
