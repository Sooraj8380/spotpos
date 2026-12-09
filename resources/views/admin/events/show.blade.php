@extends('admin.layouts.app')

@section('title', $event->name)
@section('page-title', $event->name)
@section('page-subtitle', 'Event Code: ' . $event->code . ' • ' . $event->place)

@push('styles')
<style>
    .event-split-pane {
        border-bottom: 1px solid var(--border-color);
    }

    @media (min-width: 992px) {
        .event-split-pane {
            border-bottom: 0;
            border-right: 1px solid var(--border-color);
        }
    }
</style>
@endpush

@section('content')
@php
    $counts = $eventCounts ?? [
        'orders' => $event->orders()->count(),
        'tokens' => $event->tokens()->count(),
        'payments' => \App\Models\Payment::query()->whereHas('order', fn ($oq) => $oq->where('event_id', $event->id))->count(),
    ];
@endphp

<div class="saas-card overflow-hidden">
    <!-- Unified Header: Event Identity & Navigation Tabs -->
    <div class="saas-card-header flex-wrap gap-3 bg-white">
        <div class="d-flex flex-wrap align-items-center gap-2">
            <a href="{{ route('admin.events.index') }}" class="btn btn-sm btn-light border me-1" title="Back to Events">
                <i class="bi bi-arrow-left"></i>
            </a>
            <div>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <h3 class="h6 fw-bold mb-0">{{ $event->name }}</h3>
                    <span class="badge-soft badge-soft-primary">{{ $event->code }}</span>
                    @if ($event->is_active)
                        <span class="badge-soft badge-soft-success"><i class="bi bi-check-circle-fill me-1"></i>Active</span>
                    @else
                        <span class="badge-soft badge-soft-secondary"><i class="bi bi-pause-circle-fill me-1"></i>Inactive</span>
                    @endif
                </div>
                <div class="text-secondary mt-1" style="font-size: 0.78rem;">
                    <i class="bi bi-geo-alt me-1"></i>{{ $event->place }} &mdash; {{ $event->address }}
                    &bull; <i class="bi bi-telephone me-1"></i>{{ $event->phone_number }}
                </div>
            </div>
        </div>

        <div class="d-flex flex-wrap align-items-center justify-content-end gap-2 ms-auto">
            <a href="{{ route('admin.events.show', $event) }}" class="btn btn-sm btn-primary">
                <i class="bi bi-grid-1x2 me-1"></i> Event Overview
            </a>
            <a href="{{ route('admin.events.orders', $event) }}" class="btn btn-sm btn-outline-primary">
                <i class="bi bi-receipt-cutoff me-1"></i> Orders
                <span class="badge bg-primary-subtle text-primary ms-1">{{ number_format($counts['orders']) }}</span>
            </a>
            <a href="{{ route('admin.events.tokens', $event) }}" class="btn btn-sm btn-outline-primary">
                <i class="bi bi-ticket-perforated me-1"></i> Tokens
                <span class="badge bg-primary-subtle text-primary ms-1">{{ number_format($counts['tokens']) }}</span>
            </a>
            <a href="{{ route('admin.events.payments', $event) }}" class="btn btn-sm btn-outline-primary">
                <i class="bi bi-credit-card-2-front me-1"></i> Payments
                <span class="badge bg-primary-subtle text-primary ms-1">{{ number_format($counts['payments']) }}</span>
            </a>
        </div>
    </div>

    <!-- Key Metrics Strip -->
    <div class="p-2 p-md-3 border-bottom bg-light bg-opacity-50">
        <div class="row g-2">
            <div class="col-6 col-xl-3">
                <div class="kpi-card">
                    <div class="d-flex justify-content-between align-items-start gap-2">
                        <div>
                            <div class="kpi-label">Total Orders</div>
                            <div class="kpi-value mt-1">{{ number_format($totalOrders) }}</div>
                        </div>
                        <div class="kpi-icon bg-info-subtle text-info">
                            <i class="bi bi-bag-check"></i>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-xl-3">
                <div class="kpi-card">
                    <div class="d-flex justify-content-between align-items-start gap-2">
                        <div>
                            <div class="kpi-label">Paid Orders</div>
                            <div class="kpi-value mt-1 text-primary">{{ number_format($paidOrders) }}</div>
                        </div>
                        <div class="kpi-icon bg-primary-subtle text-primary">
                            <i class="bi bi-check2-circle"></i>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-xl-3">
                <div class="kpi-card">
                    <div class="d-flex justify-content-between align-items-start gap-2">
                        <div>
                            <div class="kpi-label">Pending / Failed</div>
                            <div class="kpi-value mt-1 text-warning">{{ number_format($unpaidOrders) }}</div>
                        </div>
                        <div class="kpi-icon bg-warning-subtle text-warning">
                            <i class="bi bi-hourglass-split"></i>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-xl-3">
                <div class="kpi-card">
                    <div class="d-flex justify-content-between align-items-start gap-2">
                        <div>
                            <div class="kpi-label">Total Revenue</div>
                            <div class="kpi-value mt-1 text-success">{{ $currencySymbol }}{{ number_format($totalRevenue, 2) }}</div>
                        </div>
                        <div class="kpi-icon bg-success-subtle text-success">
                            <i class="bi bi-cash-stack"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Bottom Split inside the same card: Event Details & Event QR Code -->
    <div class="row g-0">
        <!-- Event Details -->
        <div class="col-lg-7 col-xl-8 p-2 p-md-3 event-split-pane">
            <div class="d-flex align-items-center justify-content-between mb-2">
                <h4 class="h6 fw-bold mb-0">Event Details</h4>
                <a href="{{ route('admin.events.edit', ['event' => $event, 'redirect' => 'show']) }}" class="btn btn-sm btn-outline-secondary">
                    <i class="bi bi-pencil me-1"></i> Edit Event
                </a>
            </div>

            <div class="row g-2">
                <div class="col-sm-6">
                    <div class="p-2 px-3 bg-light bg-opacity-50 border rounded-3 h-100">
                        <div class="text-secondary text-uppercase fw-bold mb-1" style="font-size: 0.68rem; letter-spacing: 0.05em;">
                            <i class="bi bi-calendar-event me-1"></i>Event Name
                        </div>
                        <div class="fw-semibold text-dark">{{ $event->name }}</div>
                    </div>
                </div>
                <div class="col-sm-6">
                    <div class="p-2 px-3 bg-light bg-opacity-50 border rounded-3 h-100">
                        <div class="text-secondary text-uppercase fw-bold mb-1" style="font-size: 0.68rem; letter-spacing: 0.05em;">
                            <i class="bi bi-upc-scan me-1"></i>Event Code
                        </div>
                        <div class="fw-semibold font-monospace text-dark">{{ $event->code }}</div>
                    </div>
                </div>
                <div class="col-sm-6">
                    <div class="p-2 px-3 bg-light bg-opacity-50 border rounded-3 h-100">
                        <div class="text-secondary text-uppercase fw-bold mb-1" style="font-size: 0.68rem; letter-spacing: 0.05em;">
                            <i class="bi bi-geo-alt me-1"></i>Place
                        </div>
                        <div class="fw-medium text-dark">{{ $event->place }}</div>
                    </div>
                </div>
                <div class="col-sm-6">
                    <div class="p-2 px-3 bg-light bg-opacity-50 border rounded-3 h-100">
                        <div class="text-secondary text-uppercase fw-bold mb-1" style="font-size: 0.68rem; letter-spacing: 0.05em;">
                            <i class="bi bi-telephone me-1"></i>Phone Number
                        </div>
                        <div class="fw-medium font-monospace text-dark">{{ $event->phone_number }}</div>
                    </div>
                </div>
                <div class="col-12">
                    <div class="p-2 px-3 bg-light bg-opacity-50 border rounded-3 h-100">
                        <div class="text-secondary text-uppercase fw-bold mb-1" style="font-size: 0.68rem; letter-spacing: 0.05em;">
                            <i class="bi bi-signpost-2 me-1"></i>Address
                        </div>
                        <div class="fw-medium text-dark">{{ $event->address }}</div>
                    </div>
                </div>
                <div class="col-md-7">
                    <div class="p-2 px-3 bg-light bg-opacity-50 border rounded-3 h-100">
                        <div class="text-secondary text-uppercase fw-bold mb-1" style="font-size: 0.68rem; letter-spacing: 0.05em;">
                            <i class="bi bi-card-text me-1"></i>Details
                        </div>
                        <div class="text-dark">{{ $event->details ?: 'No additional details provided.' }}</div>
                    </div>
                </div>
                <div class="col-md-5">
                    <div class="p-2 px-3 bg-light bg-opacity-50 border rounded-3 h-100">
                        <div class="text-secondary text-uppercase fw-bold mb-1" style="font-size: 0.68rem; letter-spacing: 0.05em;">
                            <i class="bi bi-clock me-1"></i>Created At
                        </div>
                        <div class="fw-medium text-dark">{{ $event->created_at->format('d M Y, h:i A') }}</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Event QR Code -->
        <div class="col-lg-5 col-xl-4 p-2 p-md-3">
            <div class="d-flex align-items-center justify-content-between mb-2">
                <h4 class="h6 fw-bold mb-0"><i class="bi bi-qr-code me-1 text-primary"></i> Event QR Code</h4>
            </div>

            <div class="border rounded-3 p-2 p-md-3 bg-light bg-opacity-50 text-center">
                @if ($event->qr_code_url)
                    <div class="p-2 bg-white rounded-3 border d-inline-block mb-2" id="printableQrCard">
                        <img src="{{ $event->qr_code_url }}" alt="QR Code for {{ $event->name }}" style="width: 190px; height: 190px;">
                    </div>
                @endif

                <div class="mb-2 text-start">
                    <label class="form-label small fw-medium text-secondary mb-1">QR Ordering Link</label>
                    <div class="input-group input-group-sm">
                        <input type="text" class="form-control font-monospace bg-white" id="eventQrPayloadInput" value="{{ $event->qr_payload }}" readonly>
                        <button class="btn btn-outline-secondary bg-white" type="button" id="copyQrPayloadBtn" title="Copy URL">
                            <i class="bi bi-clipboard"></i>
                        </button>
                    </div>
                </div>

                <div class="d-grid gap-2">
                    <a href="{{ route('admin.events.qr.download', [$event, 'format' => 'png']) }}" class="btn btn-primary btn-sm">
                        <i class="bi bi-download me-1"></i> Download QR (PNG)
                    </a>
                    <div class="row g-2">
                        <div class="col-6">
                            <a href="{{ route('admin.events.qr.download', [$event, 'format' => 'svg']) }}" class="btn btn-outline-dark btn-sm w-100 bg-white">
                                <i class="bi bi-filetype-svg me-1"></i> SVG
                            </a>
                        </div>
                        <div class="col-6">
                            <button type="button" class="btn btn-outline-secondary btn-sm w-100 bg-white" onclick="window.print()">
                                <i class="bi bi-printer me-1"></i> Print QR
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Stall Products & Stock Availability -->
<div class="saas-card mt-2">
    <div class="saas-card-header flex-wrap gap-2">
        <div>
            <h4 class="h6 fw-bold mb-0"><i class="bi bi-box-seam me-1 text-primary"></i> Stall Menu Products ({{ $event->products->count() }})</h4>
            <div class="text-secondary" style="font-size: 0.76rem;">
                Only these products are shown on this event's QR menu. Click a status badge to toggle In Stock / Out of Stock.
            </div>
        </div>
        <a href="{{ route('admin.events.edit', ['event' => $event, 'redirect' => 'show']) }}" class="btn btn-sm btn-outline-primary">
            <i class="bi bi-pencil-square me-1"></i> Manage Selected Products
        </a>
    </div>

    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead>
                <tr>
                    <th>Image</th>
                    <th>Product</th>
                    <th>Price</th>
                    <th>GST</th>
                    <th>Discount</th>
                    <th>Event Stock Status</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($event->products as $product)
                    @php($isEventInStock = ($product->pivot->stock_status ?? \App\Models\Product::STOCK_IN_STOCK) === \App\Models\Product::STOCK_IN_STOCK)
                    <tr>
                        <td>
                            @if ($product->image_url)
                                <img src="{{ $product->image_url }}" alt="{{ $product->name }}" class="product-thumb">
                            @else
                                <div class="product-thumb-placeholder"><i class="bi bi-image"></i></div>
                            @endif
                        </td>
                        <td>
                            <div class="fw-semibold">
                                {{ $product->name }}
                                @if (! $product->is_active)
                                    <span class="badge-soft badge-soft-secondary ms-1">Inactive Globally</span>
                                @endif
                            </div>
                        </td>
                        <td class="fw-semibold">{{ $currencySymbol }}{{ number_format((float) $product->price, 2) }}</td>
                        <td>{{ number_format((float) $product->gst_percentage, 2) }}%</td>
                        <td>{{ number_format((float) $product->discount_percentage, 2) }}%</td>
                        <td>
                            <form method="POST" action="{{ route('admin.events.products.toggle-stock', [$event, $product]) }}" class="d-inline">
                                @csrf
                                @method('PATCH')
                                @if ($isEventInStock)
                                    <button type="submit" class="badge-soft badge-soft-success border-0" title="Click to mark Out of Stock for this event">
                                        <i class="bi bi-check-circle-fill"></i> In Stock
                                    </button>
                                @else
                                    <button type="submit" class="badge-soft badge-soft-danger border-0" title="Click to mark In Stock for this event">
                                        <i class="bi bi-x-circle-fill"></i> Out of Stock
                                    </button>
                                @endif
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="text-center py-4 text-secondary">
                            No products selected for this event yet.
                            <a href="{{ route('admin.events.edit', ['event' => $event, 'redirect' => 'show']) }}" class="fw-semibold">Select products now</a>.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.getElementById('copyQrPayloadBtn')?.addEventListener('click', function () {
    const input = document.getElementById('eventQrPayloadInput');
    if (!input) return;
    navigator.clipboard?.writeText(input.value).then(() => {
        this.innerHTML = '<i class="bi bi-check-lg text-success"></i>';
        setTimeout(() => {
            this.innerHTML = '<i class="bi bi-clipboard"></i>';
        }, 1500);
    });
});
</script>
@endpush
