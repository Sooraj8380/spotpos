@extends('admin.layouts.app')

@section('title', 'Order ' . $order->order_number)
@section('page-title', 'Order ' . $order->order_number)
@section('page-subtitle', 'Placed on ' . $order->ordered_at->format('d M Y, h:i A'))

@section('content')
<div class="saas-card overflow-hidden">
    <!-- Unified Header: Payment Status & Navigation -->
    <div class="saas-card-header flex-wrap gap-3 bg-white">
        <div class="d-flex flex-wrap align-items-center gap-2">
            <a href="{{ route('admin.orders.index') }}" class="btn btn-sm btn-light border me-1" title="Back to Orders">
                <i class="bi bi-arrow-left"></i>
            </a>
            <div>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <h3 class="h6 fw-bold mb-0">{{ $order->order_number }}</h3>
                    <span class="badge-soft {{ $order->paymentStatusBadgeClass() }}">
                        <i class="bi bi-credit-card me-1"></i>{{ $order->paymentStatusLabel() }}
                    </span>
                </div>
                <div class="text-secondary mt-1" style="font-size: 0.78rem;">
                    Placed {{ $order->ordered_at->format('d M Y, h:i A') }}
                    &bull; {{ $order->total_products }} {{ $order->total_products === 1 ? 'item' : 'items' }}
                </div>
            </div>
        </div>
    </div>

    <!-- Key Order Metadata Grid -->
    <div class="p-3 p-md-4 border-bottom bg-light bg-opacity-50">
        <div class="row g-3">
            <!-- Customer -->
            <div class="col-sm-6 col-xl-3">
                <div class="p-3 bg-white border rounded-3 h-100">
                    <div class="text-secondary text-uppercase fw-bold mb-1" style="font-size: 0.68rem; letter-spacing: 0.05em;">
                        <i class="bi bi-person me-1"></i>Customer
                    </div>
                    <div class="fw-semibold text-dark text-truncate">{{ $order->customer_name }}</div>
                    <div class="small text-secondary mt-1">
                        <i class="bi bi-telephone me-1"></i>{{ $order->customer_mobile }}
                    </div>
                    @if ($order->whatsapp_status || ($order->isPaid() && config('services.msg91.enabled')))
                        <div class="mt-2 d-flex align-items-center justify-content-between gap-2 flex-wrap">
                            @if ($order->whatsapp_status === \App\Models\Order::WHATSAPP_STATUS_SENT)
                                <span class="badge-soft badge-soft-success" title="{{ $order->whatsapp_sent_at?->format('d M Y, h:i A') }}">
                                    <i class="bi bi-whatsapp me-1"></i>WhatsApp Sent
                                </span>
                            @elseif ($order->whatsapp_status === \App\Models\Order::WHATSAPP_STATUS_PENDING)
                                <span class="badge-soft badge-soft-warning">
                                    <i class="bi bi-whatsapp me-1"></i>WhatsApp Queued
                                </span>
                            @elseif ($order->whatsapp_status === \App\Models\Order::WHATSAPP_STATUS_FAILED)
                                <span class="badge-soft badge-soft-danger" title="{{ $order->whatsapp_error }}">
                                    <i class="bi bi-whatsapp me-1"></i>WhatsApp Failed
                                </span>
                            @else
                                <span class="badge-soft badge-soft-secondary">
                                    <i class="bi bi-whatsapp me-1"></i>WhatsApp Not Sent
                                </span>
                            @endif

                            @if ($order->isPaid())
                                <form method="POST" action="{{ route('admin.orders.resend-whatsapp', $order) }}" class="d-inline">
                                    @csrf
                                    <button type="submit" class="btn btn-sm btn-outline-success py-0 px-2" style="font-size: 0.72rem;">
                                        {{ $order->whatsapp_status ? 'Resend' : 'Send' }}
                                    </button>
                                </form>
                            @endif
                        </div>
                    @endif
                </div>
            </div>

            <!-- Event -->
            <div class="col-sm-6 col-xl-3">
                <div class="p-3 bg-white border rounded-3 h-100">
                    <div class="text-secondary text-uppercase fw-bold mb-1" style="font-size: 0.68rem; letter-spacing: 0.05em;">
                        <i class="bi bi-calendar-event me-1"></i>Event
                    </div>
                    @if ($order->event)
                        <a href="{{ route('admin.events.orders', $order->event) }}" class="fw-semibold text-decoration-none d-block text-truncate">
                            {{ $order->event->name }}
                        </a>
                        <div class="mt-1">
                            <span class="badge-soft badge-soft-primary">{{ $order->event->code }}</span>
                        </div>
                    @else
                        <div class="text-secondary small">—</div>
                    @endif
                </div>
            </div>

            <!-- Issued Token -->
            <div class="col-sm-6 col-xl-3">
                <div class="p-3 bg-white border rounded-3 h-100 d-flex flex-column justify-content-between">
                    <div class="text-secondary text-uppercase fw-bold mb-1" style="font-size: 0.68rem; letter-spacing: 0.05em;">
                        <i class="bi bi-ticket-perforated me-1"></i>Issued Token
                    </div>
                    @if ($order->token)
                        <div class="d-flex align-items-center justify-content-between gap-2 mt-1 flex-wrap">
                            <span class="fs-5 fw-bold text-primary lh-1">{{ $order->token->token_number }}</span>
                            <div class="d-flex align-items-center gap-1">
                                <button
                                    type="button"
                                    class="btn btn-sm btn-outline-primary py-1 px-2"
                                    style="font-size: 0.76rem;"
                                    data-token-url="{{ route('admin.tokens.show', $order->token) }}"
                                    data-token-number="{{ $order->token->token_number }}"
                                >
                                    Details
                                </button>
                                <form method="POST" action="{{ route('admin.tokens.print', $order->token) }}" class="d-inline">
                                    @csrf
                                    <button
                                        type="submit"
                                        class="btn btn-sm btn-outline-success py-1 px-2"
                                        style="font-size: 0.76rem;"
                                        title="Direct Print Token"
                                    >
                                        <i class="bi bi-printer"></i>
                                    </button>
                                </form>
                            </div>
                        </div>
                    @else
                        <div class="text-secondary small">Generated automatically upon payment verification.</div>
                    @endif
                </div>
            </div>

            <!-- Grand Total -->
            <div class="col-sm-6 col-xl-3">
                <div class="p-3 bg-white border rounded-3 h-100">
                    <div class="text-secondary text-uppercase fw-bold mb-1" style="font-size: 0.68rem; letter-spacing: 0.05em;">
                        <i class="bi bi-cash-stack me-1"></i>Grand Total
                    </div>
                    <div class="fs-5 fw-bold text-primary lh-sm">{{ $currencySymbol }}{{ number_format((float) $order->total_amount, 2) }}</div>
                    <div class="small text-secondary mt-1">
                        @if ($order->payments->isNotEmpty())
                            Method: <span class="fw-semibold text-uppercase text-dark">{{ $order->payments->first()->payment_method ?? '—' }}</span>
                        @else
                            Payment {{ ucfirst($order->payment_status) }}
                        @endif
                    </div>
                </div>
            </div>
        </div>

        @if ($order->notes)
            <div class="mt-3 p-2 px-3 bg-white border rounded-3 d-flex align-items-start gap-2">
                <i class="bi bi-chat-left-text text-secondary mt-1"></i>
                <div class="small">
                    <span class="fw-semibold text-secondary me-1">Order Notes:</span>
                    <span>{{ $order->notes }}</span>
                </div>
            </div>
        @endif
    </div>

    <!-- Ordered Products & Pricing Summary -->
    <div class="p-3 p-md-4 border-bottom">
        <div class="d-flex align-items-center justify-content-between mb-3">
            <h4 class="h6 fw-bold mb-0">Ordered Products ({{ $order->total_products }})</h4>
            <span class="small text-secondary">Itemized breakdown &amp; taxes</span>
        </div>

        <div class="table-responsive border rounded-3">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th>Product</th>
                        <th class="text-end">Unit Price</th>
                        <th class="text-center">Qty</th>
                        <th class="text-end">Discount</th>
                        <th class="text-end">GST</th>
                        <th class="text-end">Line Total</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($order->items as $item)
                        @php($hasDiscount = (float) $item->discount_amount > 0)
                        <tr>
                            <td class="fw-semibold text-dark">{{ $item->product_name }}</td>
                            <td class="text-end text-secondary">{{ $currencySymbol }}{{ number_format((float) $item->unit_price, 2) }}</td>
                            <td class="text-center">
                                <span class="badge-soft badge-soft-secondary">{{ $item->quantity }}</span>
                            </td>
                            <td class="text-end {{ $hasDiscount ? 'text-danger' : 'text-secondary' }}">
                                {{ $hasDiscount ? '-' : '' }}{{ $currencySymbol }}{{ number_format((float) $item->discount_amount, 2) }}
                                <span class="text-secondary" style="font-size: 0.72rem;">({{ number_format((float) $item->discount_percentage, 1) }}%)</span>
                            </td>
                            <td class="text-end text-secondary">
                                {{ $currencySymbol }}{{ number_format((float) $item->gst_amount, 2) }}
                                <span style="font-size: 0.72rem;">({{ number_format((float) $item->gst_percentage, 1) }}%)</span>
                            </td>
                            <td class="text-end fw-bold text-dark">{{ $currencySymbol }}{{ number_format((float) $item->line_total, 2) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <!-- Compact Right-Aligned Totals -->
        <div class="row justify-content-end mt-3">
            <div class="col-md-6 col-lg-5 col-xl-4">
                <div class="bg-light rounded-3 p-3 border">
                    <div class="d-flex justify-content-between small mb-2">
                        <span class="text-secondary">Subtotal</span>
                        <span class="fw-semibold">{{ $currencySymbol }}{{ number_format((float) $order->subtotal, 2) }}</span>
                    </div>
                    <div class="d-flex justify-content-between small mb-2">
                        <span class="text-secondary">Total Discount</span>
                        <span class="fw-semibold {{ (float) $order->discount_amount > 0 ? 'text-danger' : 'text-secondary' }}">
                            -{{ $currencySymbol }}{{ number_format((float) $order->discount_amount, 2) }}
                        </span>
                    </div>
                    <div class="d-flex justify-content-between small pb-2 mb-2 border-bottom">
                        <span class="text-secondary">Total GST</span>
                        <span class="fw-semibold">{{ $currencySymbol }}{{ number_format((float) $order->gst_amount, 2) }}</span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="fw-bold">Grand Total</span>
                        <span class="fs-6 fw-bold text-primary">{{ $currencySymbol }}{{ number_format((float) $order->total_amount, 2) }}</span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Payment Details -->
    <div class="p-3 p-md-4">
        <div class="d-flex align-items-center justify-content-between mb-3">
            <h4 class="h6 fw-bold mb-0">Payment Details</h4>
            <span class="badge-soft {{ $order->paymentStatusBadgeClass() }}">{{ $order->paymentStatusLabel() }}</span>
        </div>

        @forelse ($order->payments as $payment)
            <div class="border rounded-3 p-3 bg-light bg-opacity-50 {{ !$loop->last ? 'mb-3' : '' }}">
                <div class="row g-2 mb-3">
                    <div class="col-6 col-md-3">
                        <div class="text-secondary" style="font-size: 0.74rem;">Amount</div>
                        <div class="fw-bold text-dark">{{ $currencySymbol }}{{ number_format((float) $payment->amount, 2) }}</div>
                        <div class="text-secondary text-uppercase" style="font-size: 0.7rem;">{{ $payment->gateway_mode ?? 'test' }} &bull; {{ $payment->gateway_status ?? $payment->status }}</div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="text-secondary" style="font-size: 0.74rem;">Method / RRN</div>
                        <div class="small fw-semibold text-dark">{{ $payment->methodSummary() }}</div>
                        @if ($payment->acquirer_rrn || $payment->acquirer_upi_txn_id)
                            <div class="text-secondary font-monospace" style="font-size: 0.7rem;">RRN: {{ $payment->acquirer_rrn ?? $payment->acquirer_upi_txn_id }}</div>
                        @endif
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="text-secondary" style="font-size: 0.74rem;">Razorpay Order</div>
                        <div class="small font-monospace text-truncate">{{ $payment->razorpay_order_id ?? '—' }}</div>
                        @if ($payment->token_number)
                            <div class="text-primary fw-semibold" style="font-size: 0.72rem;">Token: {{ $payment->token_number }}</div>
                        @endif
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="text-secondary" style="font-size: 0.74rem;">Razorpay Payment</div>
                        <div class="small font-monospace text-truncate">{{ $payment->razorpay_payment_id ?? '—' }}</div>
                        @if ($payment->verified_at)
                            <div class="text-secondary" style="font-size: 0.7rem;">Verified {{ $payment->verified_at->format('d M, h:i A') }}</div>
                        @endif
                    </div>
                </div>
                <a href="{{ route('admin.payments.show', $payment) }}" class="btn btn-sm btn-outline-secondary w-100 bg-white">
                    <i class="bi bi-shield-check me-1"></i> View Payment Verification
                </a>
            </div>
        @empty
            <div class="border rounded-3 p-3 text-secondary small bg-light bg-opacity-50">
                No payment records associated yet.
            </div>
        @endforelse
    </div>
</div>
@endsection
