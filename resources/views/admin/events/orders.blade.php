@extends('admin.layouts.app')

@section('title', $event->name . ' - Orders')
@section('page-title', 'Event Order Records')
@section('page-subtitle', $event->name . ' (' . $event->code . ') • ' . $event->place)

@section('content')
@include('admin.events._nav_banner', ['activeTab' => 'orders'])

<!-- Event KPI Cards -->
<div class="row g-2 mb-2">
    <div class="col-6 col-md-3">
        <div class="kpi-card">
            <div class="kpi-label">Total Orders</div>
            <div class="kpi-value mt-1">{{ number_format($totalOrders) }}</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="kpi-card">
            <div class="kpi-label">Paid Orders</div>
            <div class="kpi-value mt-1 text-primary">{{ number_format($paidOrders) }}</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="kpi-card">
            <div class="kpi-label">Pending / Failed</div>
            <div class="kpi-value mt-1 text-warning">{{ number_format($unpaidOrders) }}</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="kpi-card">
            <div class="kpi-label">Total Revenue</div>
            <div class="kpi-value mt-1 text-success">{{ $currencySymbol }}{{ number_format($totalRevenue, 2) }}</div>
        </div>
    </div>
</div>

<!-- Orders Table -->
@php
    $eventExportParams = array_filter([
        'event_id' => $event->id,
        'search' => $search,
        'date_from' => $dateFrom,
        'date_to' => $dateTo,
        'payment_status' => $paymentStatus,
    ], fn ($v) => $v !== null && $v !== '');
@endphp
<div class="saas-card">
    <div class="saas-card-header flex-column align-items-stretch gap-3">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div class="d-flex align-items-center gap-2">
                <h3 class="h6 fw-bold mb-0">Event Orders</h3>
                <span class="badge-soft badge-soft-secondary">{{ number_format($orders->total()) }} {{ $orders->total() === 1 ? 'order' : 'orders' }}</span>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <a href="{{ route('admin.orders.export', array_merge($eventExportParams, ['format' => 'xlsx'])) }}" class="btn btn-sm btn-success">
                    <i class="bi bi-file-earmark-excel me-1"></i> Export Excel
                </a>
                <a href="{{ route('admin.orders.export', array_merge($eventExportParams, ['format' => 'pdf'])) }}" class="btn btn-sm btn-danger">
                    <i class="bi bi-file-earmark-pdf me-1"></i> Export PDF
                </a>
            </div>
        </div>

        <form method="GET" action="{{ route('admin.events.orders', $event) }}" class="row g-2 align-items-end w-100">
            <div class="col-md-4">
                <label class="form-label small fw-medium mb-1">Search</label>
                <input type="text" name="search" value="{{ $search }}" class="form-control form-control-sm" placeholder="Order ID, Token, Customer...">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-medium mb-1">From Date</label>
                <input type="date" name="date_from" value="{{ $dateFrom }}" class="form-control form-control-sm">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-medium mb-1">To Date</label>
                <input type="date" name="date_to" value="{{ $dateTo }}" class="form-control form-control-sm">
            </div>
            <div class="col-6 col-md-3">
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
                <a href="{{ route('admin.events.orders', $event) }}" class="btn btn-sm btn-icon btn-outline-secondary" title="Reset"><i class="bi bi-arrow-counterclockwise"></i></a>
            </div>
        </form>
    </div>

    <div class="table-responsive">
        <table class="table table-hover table-nowrap table-sticky-actions mb-0">
            <thead>
                <tr>
                    <th>Order ID</th>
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
                        <td colspan="11" class="text-center py-5 text-secondary">
                            <i class="bi bi-receipt fs-2 d-block mb-2 opacity-50"></i>
                            No orders found under this event.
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
