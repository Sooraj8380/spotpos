@extends('admin.layouts.app')

@section('title', $event->name . ' - Payments')
@section('page-title', 'Event Payment Records')
@section('page-subtitle', $event->name . ' (' . $event->code . ') • ' . $event->place)

@section('content')
@include('admin.events._nav_banner', ['activeTab' => 'payments'])

<!-- Event Payment KPI Cards -->
<div class="row g-2 mb-2">
    <div class="col-6 col-md-3">
        <div class="kpi-card">
            <div class="kpi-label">Total Transactions</div>
            <div class="kpi-value mt-1">{{ number_format($totalPayments) }}</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="kpi-card">
            <div class="kpi-label">Successful Payments</div>
            <div class="kpi-value mt-1 text-success">{{ number_format($successPayments) }}</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="kpi-card">
            <div class="kpi-label">Pending / Failed</div>
            <div class="kpi-value mt-1 text-warning">{{ number_format($pendingOrFailed) }}</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="kpi-card">
            <div class="kpi-label">Total Collected</div>
            <div class="kpi-value mt-1 text-primary">{{ $currencySymbol }}{{ number_format($totalCollected, 2) }}</div>
        </div>
    </div>
</div>

<!-- Payments Table -->
<div class="saas-card">
    <div class="saas-card-header">
        <form method="GET" action="{{ route('admin.events.payments', $event) }}" class="row g-2 align-items-end w-100">
            <div class="col-md-4">
                <label class="form-label small fw-medium mb-1">Search</label>
                <input type="text" name="search" value="{{ $search }}" class="form-control form-control-sm" placeholder="Razorpay Order/Payment ID, Order #, Customer...">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-medium mb-1">From Date</label>
                <input type="date" name="date_from" value="{{ $dateFrom }}" class="form-control form-control-sm">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-medium mb-1">To Date</label>
                <input type="date" name="date_to" value="{{ $dateTo }}" class="form-control form-control-sm">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-medium mb-1">Status</label>
                <select name="status" class="form-select form-select-sm">
                    <option value="">All Statuses</option>
                    @foreach (\App\Models\Payment::STATUSES as $k => $label)
                        <option value="{{ $k }}" {{ $status === $k ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-2 d-flex gap-1">
                <button type="submit" class="btn btn-sm btn-primary w-100">Filter</button>
                <a href="{{ route('admin.events.payments', $event) }}" class="btn btn-sm btn-icon btn-outline-secondary" title="Reset"><i class="bi bi-arrow-counterclockwise"></i></a>
            </div>
        </form>
    </div>

    <div class="table-responsive">
        <table class="table table-hover table-nowrap table-sticky-actions mb-0">
            <thead>
                <tr>
                    <th>Order #</th>
                    <th>Token</th>
                    <th>Customer</th>
                    <th>Razorpay Order ID</th>
                    <th>Razorpay Payment ID</th>
                    <th class="text-end">Amount</th>
                    <th>Method</th>
                    <th>Status</th>
                    <th>Payment Date</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($payments as $payment)
                    <tr>
                        <td>
                            @if ($payment->order)
                                <a href="{{ route('admin.orders.show', $payment->order) }}" class="fw-semibold text-decoration-none">
                                    {{ $payment->order->order_number }}
                                </a>
                            @else
                                <span class="text-secondary">—</span>
                            @endif
                        </td>
                        <td>
                            @if ($payment->order?->token)
                                <button
                                    type="button"
                                    class="btn btn-link p-0 fw-bold text-primary text-decoration-none"
                                    data-token-url="{{ route('admin.tokens.show', $payment->order->token) }}"
                                    data-token-number="{{ $payment->order->token->token_number }}"
                                >
                                    {{ $payment->order->token->token_number }}
                                </button>
                            @else
                                <span class="text-secondary small">—</span>
                            @endif
                        </td>
                        <td>
                            <div class="fw-medium">{{ $payment->order->customer_name ?? '—' }}</div>
                            <div class="text-secondary" style="font-size: 0.74rem;">{{ $payment->order->customer_mobile ?? '' }}</div>
                        </td>
                        <td class="font-monospace small">{{ $payment->razorpay_order_id ?? '—' }}</td>
                        <td class="font-monospace small">{{ $payment->razorpay_payment_id ?? '—' }}</td>
                        <td class="text-end fw-bold">
                            {{ $currencySymbol }}{{ number_format((float) $payment->amount, 2) }}
                            @if ($payment->refunded_amount > 0)
                                <div class="text-danger" style="font-size: 0.72rem;">Refunded: {{ $currencySymbol }}{{ number_format((float) $payment->refunded_amount, 2) }}</div>
                            @endif
                        </td>
                        <td class="text-uppercase small text-secondary">{{ $payment->payment_method ?? '—' }}</td>
                        <td><span class="badge-soft {{ $payment->statusBadgeClass() }}">{{ ucfirst($payment->status) }}</span></td>
                        <td class="small text-secondary">{{ ($payment->payment_date ?? $payment->created_at)->format('d M Y, h:i A') }}</td>
                        <td class="text-end">
                            <a href="{{ route('admin.payments.show', $payment) }}" class="btn btn-sm btn-outline-primary">
                                <i class="bi bi-shield-check me-1"></i> Details
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="10" class="text-center py-5 text-secondary">No payments found for this event.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($payments->hasPages())
        <div class="saas-card-body border-top py-3">
            {{ $payments->links() }}
        </div>
    @endif
</div>
@endsection
