@extends('admin.layouts.app')

@section('title', 'Payment #' . $payment->id)
@section('page-title', 'Payment Details #' . $payment->id)
@section('page-subtitle', 'Razorpay Order: ' . ($payment->razorpay_order_id ?? 'N/A'))

@section('content')
<div class="row g-4">
    <div class="col-lg-7">
        <div class="saas-card mb-4">
            <div class="saas-card-header">
                <h3 class="h6 fw-bold mb-0">Transaction Summary</h3>
                <span class="badge-soft {{ $payment->statusBadgeClass() }}">{{ ucfirst($payment->status) }}</span>
            </div>
            <div class="saas-card-body">
                <div class="row g-3">
                    <div class="col-6">
                        <div class="small text-secondary">Order Number</div>
                        <div class="fw-semibold">{{ $payment->order->order_number }}</div>
                    </div>
                    <div class="col-6">
                        <div class="small text-secondary">Amount</div>
                        <div class="fw-bold fs-5">{{ $currencySymbol }}{{ number_format((float) $payment->amount, 2) }} ({{ $payment->currency }})</div>
                    </div>
                    <div class="col-6">
                        <div class="small text-secondary">Razorpay Order ID</div>
                        <div class="font-monospace small">{{ $payment->razorpay_order_id ?? '—' }}</div>
                    </div>
                    <div class="col-6">
                        <div class="small text-secondary">Razorpay Payment ID</div>
                        <div class="font-monospace small">{{ $payment->razorpay_payment_id ?? '—' }}</div>
                    </div>
                    <div class="col-6">
                        <div class="small text-secondary">Payment Method</div>
                        <div class="text-uppercase fw-medium">{{ $payment->payment_method ?? '—' }}</div>
                    </div>
                    <div class="col-6">
                        <div class="small text-secondary">Verified At</div>
                        <div>{{ $payment->verified_at ? $payment->verified_at->format('d M Y, h:i A') : 'Not verified yet' }}</div>
                    </div>
                    @if ($payment->failure_reason)
                        <div class="col-12">
                            <div class="alert alert-danger small mb-0">{{ $payment->failure_reason }}</div>
                        </div>
                    @endif
                </div>
            </div>
        </div>

        <div class="saas-card">
            <div class="saas-card-header"><h3 class="h6 fw-bold mb-0">Verification &amp; Webhook Payload</h3></div>
            <div class="saas-card-body">
                <div class="mb-3">
                    <div class="small fw-semibold text-secondary mb-1">Verification Payload</div>
                    <pre class="bg-light p-3 rounded small mb-0">{{ json_encode($payment->verification_payload, JSON_PRETTY_PRINT) }}</pre>
                </div>
                <div>
                    <div class="small fw-semibold text-secondary mb-1">Webhook Payload</div>
                    <pre class="bg-light p-3 rounded small mb-0">{{ json_encode($payment->webhook_payload, JSON_PRETTY_PRINT) }}</pre>
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="saas-card mb-4">
            <div class="saas-card-header"><h3 class="h6 fw-bold mb-0">Server-Side Gateway Verification</h3></div>
            <div class="saas-card-body">
                <p class="small text-secondary">Verify this transaction directly against Razorpay's server API using your configured Key ID &amp; Secret.</p>
                <form method="POST" action="{{ route('admin.payments.sync', $payment) }}">
                    @csrf
                    <button type="submit" class="btn btn-primary w-100" {{ ! $payment->razorpay_payment_id ? 'disabled' : '' }}>
                        <i class="bi bi-shield-check me-1"></i> Verify with Razorpay API
                    </button>
                </form>
            </div>
        </div>

        @if (auth()->user()?->isSuperAdmin() && $payment->status === \App\Models\Payment::STATUS_SUCCESS)
            <div class="saas-card">
                <div class="saas-card-header"><h3 class="h6 fw-bold mb-0">Record Refund</h3></div>
                <div class="saas-card-body">
                    <form method="POST" action="{{ route('admin.payments.refund', $payment) }}" data-confirm="Mark this payment as refunded?">
                        @csrf
                        <div class="mb-3">
                            <label class="form-label small fw-medium">Refund Amount ({{ $currencySymbol }})</label>
                            <input type="number" step="0.01" min="0.01" max="{{ $payment->amount }}" name="refund_amount" value="{{ $payment->amount }}" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-medium">Razorpay Refund ID (optional)</label>
                            <input type="text" name="refund_id" class="form-control" placeholder="rfnd_...">
                        </div>
                        <button type="submit" class="btn btn-outline-danger w-100">
                            <i class="bi bi-arrow-counterclockwise me-1"></i> Process / Record Refund
                        </button>
                    </form>
                </div>
            </div>
        @endif
    </div>
</div>
@endsection
