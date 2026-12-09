@extends('admin.layouts.app')

@section('title', 'Orders')
@section('page-title', 'Order Management')
@section('page-subtitle', 'Track QR orders, verify payment status, and print receipts')

@section('content')
@php
    $exportParams = array_filter([
        'search' => $search,
        'event_id' => $eventId,
        'date_from' => $dateFrom,
        'date_to' => $dateTo,
        'payment_status' => $paymentStatus,
    ], fn ($v) => $v !== null && $v !== '');
@endphp

<div class="saas-card">
    <div class="saas-card-header flex-column align-items-stretch gap-3">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div class="d-flex align-items-center gap-2">
                <h3 class="h6 fw-bold mb-0">Orders List</h3>
                <span class="badge-soft badge-soft-secondary">{{ number_format($orders->total()) }} {{ $orders->total() === 1 ? 'order' : 'orders' }}</span>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <a href="{{ route('admin.orders.export', array_merge($exportParams, ['format' => 'xlsx'])) }}" class="btn btn-sm btn-success">
                    <i class="bi bi-file-earmark-excel me-1"></i> Export Excel
                </a>
                <a href="{{ route('admin.orders.export', array_merge($exportParams, ['format' => 'pdf'])) }}" class="btn btn-sm btn-danger">
                    <i class="bi bi-file-earmark-pdf me-1"></i> Export PDF
                </a>
            </div>
        </div>

        <form method="GET" action="{{ route('admin.orders.index') }}" class="row g-2 align-items-end w-100">
            <div class="col-md-3">
                <label class="form-label small fw-medium mb-1">Search</label>
                <input type="text" name="search" value="{{ $search }}" class="form-control form-control-sm" placeholder="Order ID, Token, Customer...">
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
            <div class="col-6 col-md-2">
                <label class="form-label small fw-medium mb-1">Payment Status</label>
                <select name="payment_status" class="form-select form-select-sm">
                    <option value="">All Payments</option>
                    @foreach (\App\Models\Order::PAYMENT_STATUSES as $k => $label)
                        <option value="{{ $k }}" {{ $paymentStatus === $k ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-1 d-flex gap-1">
                <button type="submit" class="btn btn-sm btn-primary w-100">Go</button>
                <a href="{{ route('admin.orders.index') }}" class="btn btn-sm btn-icon btn-outline-secondary" title="Reset"><i class="bi bi-arrow-counterclockwise"></i></a>
            </div>
        </form>
    </div>

    <div class="table-responsive">
        <table class="table table-hover table-nowrap table-sticky-actions mb-0">
            <thead>
                <tr>
                    <th>Order ID</th>
                    <th>Event / City</th>
                    <th>Token</th>
                    <th>Customer</th>
                    <th class="text-center">Items</th>
                    <th class="text-end">Subtotal</th>
                    <th class="text-end">GST</th>
                    <th class="text-end">Discount</th>
                    <th class="text-end">Total</th>
                    <th>Payment</th>
                    <th>Order Date</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($orders as $order)
                    <tr>
                        <td>
                            <a href="{{ route('admin.orders.show', $order) }}" class="fw-semibold text-decoration-none">
                                {{ $order->order_number }}
                            </a>
                            <span class="text-secondary ms-1" style="font-size: 0.72rem;">#{{ $order->id }}</span>
                        </td>
                        <td>
                            @if ($order->event)
                                <div class="fw-medium small">{{ $order->event->name }}</div>
                                <div class="text-secondary" style="font-size: 0.72rem;">{{ $order->event->place }}</div>
                            @else
                                <span class="badge-soft badge-soft-secondary">General</span>
                            @endif
                        </td>
                        <td>
                            @if ($order->token)
                                <button
                                    type="button"
                                    class="btn btn-link p-0 fw-bold text-primary text-decoration-none"
                                    data-token-url="{{ route('admin.tokens.show', $order->token) }}"
                                    data-token-number="{{ $order->token_number }}"
                                >
                                    {{ $order->token_number }}
                                </button>
                            @elseif ($order->token_number)
                                <span class="fw-bold text-primary">{{ $order->token_number }}</span>
                            @else
                                <span class="text-secondary small">—</span>
                            @endif
                        </td>
                        <td>
                            <span class="fw-medium">{{ $order->customer_name }}</span>
                            <span class="text-secondary ms-1" style="font-size: 0.75rem;">{{ $order->customer_mobile }}</span>
                        </td>
                        <td class="text-center fw-semibold">{{ $order->total_products }}</td>
                        <td class="text-end">{{ $currencySymbol }}{{ number_format((float) $order->subtotal, 2) }}</td>
                        <td class="text-end text-secondary">{{ $currencySymbol }}{{ number_format((float) $order->gst_amount, 2) }}</td>
                        <td class="text-end text-danger">-{{ $currencySymbol }}{{ number_format((float) $order->discount_amount, 2) }}</td>
                        <td class="text-end fw-bold">{{ $currencySymbol }}{{ number_format((float) $order->total_amount, 2) }}</td>
                        <td>
                            <span class="badge-soft {{ $order->paymentStatusBadgeClass() }}">
                                {{ $order->paymentStatusLabel() }}
                            </span>
                        </td>
                        <td class="small text-secondary">
                            {{ $order->ordered_at->format('d M Y, h:i A') }}
                        </td>
                        <td class="text-end text-nowrap">
                            <a href="{{ route('admin.orders.show', $order) }}" class="btn btn-sm btn-icon btn-outline-primary" title="View Details">
                                <i class="bi bi-eye"></i>
                            </a>
                            <a href="{{ route('admin.orders.receipt.preview', $order) }}" target="_blank" class="btn btn-sm btn-icon btn-outline-secondary" title="Print Order Receipt">
                                <i class="bi bi-printer"></i>
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="12" class="text-center py-5 text-secondary">
                            <i class="bi bi-receipt fs-2 d-block mb-2 opacity-50"></i>
                            No orders found.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($orders->hasPages())
        <div class="saas-card-body border-top py-3">
            {{ $orders->links() }}
        </div>
    @endif
</div>
@endsection
