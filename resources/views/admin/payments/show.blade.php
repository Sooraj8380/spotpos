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
                <div class="d-flex align-items-center gap-2">
                    <span class="badge-soft badge-soft-secondary text-uppercase">{{ $payment->gateway_mode ?? 'test' }}</span>
                    <span class="badge-soft {{ $payment->statusBadgeClass() }}">{{ ucfirst($payment->status) }}</span>
                </div>
            </div>
            <div class="saas-card-body">
                <div class="row g-3">
                    <div class="col-6">
                        <div class="small text-secondary">Order Number</div>
                        <div class="fw-semibold">
                            <a href="{{ route('admin.orders.show', $payment->order) }}" class="text-decoration-none">
                                {{ $payment->order->order_number }}
                            </a>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="small text-secondary">Issued Collection Token</div>
                        @php($issuedToken = $payment->token_number ?? $payment->order?->token?->token_number)
                        <div class="fw-bold text-primary">{{ $issuedToken ?? 'Not issued yet' }}</div>
                    </div>
                    <div class="col-6">
                        <div class="small text-secondary">Amount</div>
                        <div class="fw-bold fs-5">{{ $currencySymbol }}{{ number_format((float) $payment->amount, 2) }} ({{ $payment->currency }})</div>
                    </div>
                    <div class="col-6">
                        <div class="small text-secondary">Gateway Fee / Tax</div>
                        <div class="small">
                            Fee: <span class="fw-semibold">{{ $currencySymbol }}{{ number_format((float) $payment->fee_amount, 2) }}</span>
                            &bull; Tax: <span class="fw-semibold">{{ $currencySymbol }}{{ number_format((float) $payment->tax_amount, 2) }}</span>
                        </div>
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
                        <div class="small text-secondary">Payment Method / Instrument</div>
                        <div class="fw-medium">{{ $payment->methodSummary() }}</div>
                    </div>
                    <div class="col-6">
                        <div class="small text-secondary">Gateway Status</div>
                        <div class="text-uppercase small fw-semibold">
                            {{ $payment->gateway_status ?? '—' }}
                            @if ($payment->captured)
                                <span class="badge-soft badge-soft-success ms-1">Captured</span>
                            @endif
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="small text-secondary">Acquirer RRN / UPI Txn ID</div>
                        <div class="font-monospace small">{{ $payment->acquirer_rrn ?? $payment->acquirer_upi_txn_id ?? '—' }}</div>
                    </div>
                    <div class="col-6">
                        <div class="small text-secondary">Payer Contact / Email</div>
                        <div class="small">
                            {{ $payment->payer_contact ?? '—' }}
                            @if ($payment->payer_email)
                                <div class="text-secondary">{{ $payment->payer_email }}</div>
                            @endif
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="small text-secondary">Captured At</div>
                        <div>{{ $payment->captured_at ? $payment->captured_at->format('d M Y, h:i A') : '—' }}</div>
                    </div>
                    <div class="col-6">
                        <div class="small text-secondary">Verified At</div>
                        <div>{{ $payment->verified_at ? $payment->verified_at->format('d M Y, h:i A') : 'Not verified yet' }}</div>
                    </div>
                    @if ($payment->refund_id || (float) $payment->refunded_amount > 0)
                        <div class="col-12">
                            <div class="alert alert-secondary small mb-0">
                                <strong>Refunded:</strong> {{ $currencySymbol }}{{ number_format((float) $payment->refunded_amount, 2) }}
                                &bull; Refund ID: <span class="font-monospace">{{ $payment->refund_id ?? '—' }}</span>
                                @if ($payment->refunded_at)
                                    &bull; {{ $payment->refunded_at->format('d M Y, h:i A') }}
                                @endif
                            </div>
                        </div>
                    @endif
                    @if ($payment->failure_reason || $payment->error_code)
                        <div class="col-12">
                            <div class="alert alert-danger small mb-0">
                                <div>{{ $payment->failure_reason ?? 'Payment failed.' }}</div>
                                @if ($payment->error_code || $payment->error_reason)
                                    <div class="mt-1 font-monospace" style="font-size: 0.75rem;">
                                        Code: {{ $payment->error_code ?? '—' }} | Source: {{ $payment->error_source ?? '—' }} | Step: {{ $payment->error_step ?? '—' }} | Reason: {{ $payment->error_reason ?? '—' }}
                                    </div>
                                @endif
                            </div>
                        </div>
                    @endif
                </div>
            </div>
        </div>

        <div class="saas-card mb-4">
            <div class="saas-card-header"><h3 class="h6 fw-bold mb-0">Gateway Audit Timeline ({{ $payment->logs->count() }})</h3></div>
            <div class="saas-card-body">
                @forelse ($payment->logs as $log)
                    <div class="border rounded-3 p-2 px-3 mb-2 small bg-light bg-opacity-50">
                        <div class="d-flex justify-content-between align-items-center">
                            <span class="fw-semibold">{{ $log->event_type }} <span class="badge-soft badge-soft-secondary ms-1">{{ $log->source }}</span></span>
                            <span class="text-secondary" style="font-size: 0.72rem;">HTTP {{ $log->http_status ?? '—' }} &bull; {{ $log->created_at?->format('d M Y, h:i:s A') }}</span>
                        </div>
                        @if ($log->razorpay_event_id)
                            <div class="text-secondary font-monospace" style="font-size: 0.72rem;">Event ID: {{ $log->razorpay_event_id }}</div>
                        @endif
                    </div>
                @empty
                    <div class="small text-secondary">No gateway audit events recorded yet.</div>
                @endforelse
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
                <p class="small text-secondary">Verify and reconcile this transaction directly against Razorpay's server API using your `.env` credentials.</p>
                <form method="POST" action="{{ route('admin.payments.sync', $payment) }}">
                    @csrf
                    <button type="submit" class="btn btn-primary w-100" {{ (! $payment->razorpay_payment_id && ! $payment->razorpay_order_id) ? 'disabled' : '' }}>
                        <i class="bi bi-shield-check me-1"></i> Verify / Sync with Razorpay API
                    </button>
                </form>
            </div>
        </div>

        @if (auth()->user()?->isSuperAdmin() && $payment->status === \App\Models\Payment::STATUS_SUCCESS)
            <div class="saas-card">
                <div class="saas-card-header"><h3 class="h6 fw-bold mb-0">Process Refund</h3></div>
                <div class="saas-card-body">
                    <form method="POST" action="{{ route('admin.payments.refund', $payment) }}" data-confirm="Issue refund via Razorpay and mark this order refunded?">
                        @csrf
                        <div class="mb-3">
                            <label class="form-label small fw-medium">Refund Amount ({{ $currencySymbol }})</label>
                            <input type="number" step="0.01" min="0.01" max="{{ $payment->amount }}" name="refund_amount" value="{{ $payment->amount }}" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-medium">Manual Refund ID Override (optional)</label>
                            <input type="text" name="refund_id" class="form-control" placeholder="Auto-generated by Razorpay API">
                        </div>
                        <button type="submit" class="btn btn-outline-danger w-100">
                            <i class="bi bi-arrow-counterclockwise me-1"></i> Process Refund via Razorpay
                        </button>
                    </form>
                </div>
            </div>
        @endif
    </div>
</div>
@endsection
