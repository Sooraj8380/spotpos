@extends('admin.layouts.app')

@section('title', 'Payments')
@section('page-title', 'Payment Management')
@section('page-subtitle', 'Razorpay transactions, server-side signature verification, and refunds')

@section('content')
<div class="saas-card">
    <div class="saas-card-header">
        <form method="GET" action="{{ route('admin.payments.index') }}" class="row g-2 align-items-end w-100">
            <div class="col-md-3">
                <label class="form-label small fw-medium mb-1">Search</label>
                <input type="text" name="search" value="{{ $search }}" class="form-control form-control-sm" placeholder="Payment/Order ID, Token #, RRN...">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-medium mb-1">Event / City</label>
                <select name="event_id" class="form-select form-select-sm" data-searchable-select data-search-placeholder="Search events...">
                    @if (! $isStallHandler)
                        <option value="" data-search-text="all events">All Events</option>
                        <option value="general" data-search-text="general non-event" {{ $eventId === 'general' ? 'selected' : '' }}>General / Non-Event</option>
                    @endif
                    @foreach ($events as $ev)
                        <option value="{{ $ev->id }}" data-search-text="{{ $ev->name }} {{ $ev->place }} {{ $ev->code ?? '' }}" {{ $eventId === (string) $ev->id ? 'selected' : '' }}>
                            {{ $ev->name }} ({{ $ev->place }})
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-medium mb-1">From Date</label>
                <input type="date" name="date_from" value="{{ $dateFrom }}" class="form-control form-control-sm">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-medium mb-1">To Date</label>
                <input type="date" name="date_to" value="{{ $dateTo }}" class="form-control form-control-sm">
            </div>
            <div class="col-6 col-md-1">
                <label class="form-label small fw-medium mb-1">Status</label>
                <select name="status" class="form-select form-select-sm">
                    <option value="">All</option>
                    @foreach (\App\Models\Payment::STATUSES as $k => $label)
                        <option value="{{ $k }}" {{ $status === $k ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-primary flex-fill">Filter</button>
                <a href="{{ route('admin.payments.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>

    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead>
                <tr>
                    <th>Order # / Token</th>
                    <th>Event / City</th>
                    <th>Razorpay Order / Payment ID</th>
                    <th>RRN / Ref</th>
                    <th class="text-end">Amount</th>
                    <th>Method</th>
                    <th>Status</th>
                    <th>Payment Date</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($payments as $payment)
                    @php($issuedToken = $payment->token_number ?? $payment->order?->token_number)
                    <tr>
                        <td>
                            <a href="{{ route('admin.orders.show', $payment->order) }}" class="fw-semibold text-decoration-none">
                                {{ $payment->order->order_number }}
                            </a>
                            @if ($issuedToken)
                                <div class="small fw-bold text-primary">{{ $issuedToken }}</div>
                            @endif
                        </td>
                        <td>
                            @if ($payment->order?->event)
                                <div class="fw-medium small">{{ $payment->order->event->name }}</div>
                                <div class="text-secondary" style="font-size: 0.72rem;">{{ $payment->order->event->place }}</div>
                            @else
                                <span class="badge-soft badge-soft-secondary">General</span>
                            @endif
                        </td>
                        <td class="font-monospace small">
                            <div>{{ $payment->razorpay_order_id ?? '—' }}</div>
                            <div class="text-secondary" style="font-size: 0.72rem;">{{ $payment->razorpay_payment_id ?? '—' }}</div>
                        </td>
                        <td class="font-monospace small text-secondary">{{ $payment->acquirer_rrn ?? $payment->acquirer_upi_txn_id ?? '—' }}</td>
                        <td class="text-end fw-bold">
                            {{ $currencySymbol }}{{ number_format((float) $payment->amount, 2) }}
                            <span class="badge-soft badge-soft-secondary ms-1" style="font-size: 0.65rem;">{{ strtoupper($payment->gateway_mode ?? 'test') }}</span>
                            @if ($payment->refunded_amount > 0)
                                <div class="text-danger" style="font-size: 0.72rem;">Refunded: {{ $currencySymbol }}{{ number_format((float) $payment->refunded_amount, 2) }}</div>
                            @endif
                        </td>
                        <td class="small text-secondary">{{ $payment->methodSummary() }}</td>
                        <td><span class="badge-soft {{ $payment->statusBadgeClass() }}">{{ ucfirst($payment->status) }}</span></td>
                        <td class="small text-secondary">{{ ($payment->payment_date ?? $payment->created_at)->format('d M Y, h:i A') }}</td>
                        <td class="text-end">
                            <a href="{{ route('admin.payments.show', $payment) }}" class="btn btn-sm btn-outline-primary">
                                <i class="bi bi-shield-check me-1"></i> Details
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="text-center py-5 text-secondary">No payments found.</td></tr>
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
