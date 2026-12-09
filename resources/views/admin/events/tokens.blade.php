@extends('admin.layouts.app')

@section('title', $event->name . ' - Tokens')
@section('page-title', 'Event Token Records')
@section('page-subtitle', $event->name . ' (' . $event->code . ') • ' . $event->place)

@section('content')
@include('admin.events._nav_banner', ['activeTab' => 'tokens'])

<!-- Event Token KPI Cards -->
<div class="row g-2 mb-2">
    <div class="col-12 col-md-4">
        <div class="kpi-card">
            <div class="kpi-label">Total Tokens</div>
            <div class="kpi-value mt-1">{{ number_format($totalTokens) }}</div>
        </div>
    </div>
    <div class="col-6 col-md-4">
        <div class="kpi-card">
            <div class="kpi-label">Payment Successful</div>
            <div class="kpi-value mt-1 text-success">{{ number_format($paidTokens) }}</div>
        </div>
    </div>
    <div class="col-6 col-md-4">
        <div class="kpi-card">
            <div class="kpi-label">Pending / Failed</div>
            <div class="kpi-value mt-1 text-warning">{{ number_format($unpaidTokens) }}</div>
        </div>
    </div>
</div>

<!-- Tokens Table -->
<div class="saas-card">
    <div class="saas-card-header">
        <form method="GET" action="{{ route('admin.events.tokens', $event) }}" class="row g-2 align-items-end w-100">
            <div class="col-md-4">
                <label class="form-label small fw-medium mb-1">Search Token / Order</label>
                <input type="text" name="search" value="{{ $search }}" class="form-control form-control-sm" placeholder="Token #, Order #, Customer...">
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label small fw-medium mb-1">Token Date</label>
                <input type="date" name="date" value="{{ $date }}" class="form-control form-control-sm">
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
            <div class="col-md-2 d-flex gap-1">
                <button type="submit" class="btn btn-sm btn-primary w-100">Filter</button>
                <a href="{{ route('admin.events.tokens', $event) }}" class="btn btn-sm btn-icon btn-outline-secondary" title="Reset"><i class="bi bi-arrow-counterclockwise"></i></a>
            </div>
        </form>
    </div>

    <div class="table-responsive">
        <table class="table table-hover table-nowrap table-sticky-actions mb-0">
            <thead>
                <tr>
                    <th>Token No</th>
                    <th>Order ID</th>
                    <th>Customer</th>
                    <th>Payment</th>
                    <th>Issued At</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($tokens as $token)
                    <tr>
                        <td>
                            <button
                                type="button"
                                class="btn btn-link p-0 fw-bold text-primary text-decoration-none"
                                data-token-url="{{ route('admin.tokens.show', $token) }}"
                                data-token-number="{{ $token->token_number }}"
                            >
                                {{ $token->token_number }}
                            </button>
                        </td>
                        <td>
                            @if ($token->order)
                                <a href="{{ route('admin.orders.show', $token->order) }}" class="fw-semibold text-decoration-none">
                                    {{ $token->order->order_number }}
                                </a>
                            @else
                                <span class="text-secondary">—</span>
                            @endif
                        </td>
                        <td>
                            <div class="fw-medium">{{ $token->order->customer_name ?? '—' }}</div>
                            <div class="text-secondary" style="font-size: 0.74rem;">{{ $token->order->customer_mobile ?? '' }}</div>
                        </td>
                        <td>
                            @if ($token->order)
                                <span class="badge-soft {{ $token->order->paymentStatusBadgeClass() }}">{{ $token->order->paymentStatusLabel() }}</span>
                            @else
                                <span class="text-secondary small">—</span>
                            @endif
                        </td>
                        <td class="small text-secondary">{{ $token->issued_at->format('d M Y, h:i A') }}</td>
                        <td class="text-end text-nowrap">
                            <button
                                type="button"
                                class="btn btn-sm btn-icon btn-outline-primary"
                                title="View Token Details"
                                data-token-url="{{ route('admin.tokens.show', $token) }}"
                                data-token-number="{{ $token->token_number }}"
                            >
                                <i class="bi bi-eye"></i>
                            </button>
                            <form method="POST" action="{{ route('admin.tokens.print', $token) }}" class="d-inline">
                                @csrf
                                <button type="submit" class="btn btn-sm btn-icon btn-outline-success" title="Direct Print Token">
                                    <i class="bi bi-printer"></i>
                                </button>
                            </form>
                            <a
                                href="{{ route('admin.tokens.receipt', ['token' => $token]) }}"
                                target="_blank"
                                class="btn btn-sm btn-icon btn-outline-secondary"
                                title="Preview Token Ticket"
                            >
                                <i class="bi bi-ticket-perforated"></i>
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="text-center py-5 text-secondary">No tokens found for this event.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($tokens->hasPages())
        <div class="saas-card-body border-top py-3">
            {{ $tokens->links() }}
        </div>
    @endif
</div>
@endsection
