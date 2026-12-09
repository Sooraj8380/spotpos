@extends('admin.layouts.app')

@section('title', 'Spot Counter Console')
@section('page-title', $currentEvent ? ($currentEvent->name . ' — Spot Counter') : 'Spot Counter Console')
@section('page-subtitle', $currentEvent ? ($currentEvent->place . ' • ' . $currentEvent->code . ' • Event-isolated live token feed') : 'Select an assigned event to operate the counter')

@section('content')
@if (! $currentEvent)
    <div class="saas-card">
        <div class="saas-card-body text-center py-5">
            <i class="bi bi-geo-alt fs-1 text-secondary"></i>
            <h3 class="h5 fw-bold mt-3">No Active Event Assigned</h3>
            <p class="text-secondary small mb-0">
                @if ($isStallHandler)
                    No active city event is currently assigned to your account. Please ask your Administrator to assign your next event.
                @else
                    Create an event first under Event Management to start using the Spot Counter Console.
                @endif
            </p>
        </div>
    </div>
@else
    <div class="saas-card mb-2">
        <div class="saas-card-body py-3 d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div>
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <span class="badge-soft badge-soft-primary">{{ $currentEvent->code }}</span>
                    <h3 class="h6 fw-bold mb-0">{{ $currentEvent->name }}</h3>
                    <span class="text-secondary small"><i class="bi bi-geo-alt me-1"></i>{{ $currentEvent->place }}</span>
                    @if ($currentEvent->is_active)
                        <span class="badge-soft badge-soft-success">Live Event</span>
                    @else
                        <span class="badge-soft badge-soft-secondary">Ended</span>
                    @endif
                </div>
            </div>
            <div class="d-flex align-items-center gap-3 flex-wrap">
                @if ($availableEvents->isNotEmpty())
                    <form method="GET" action="{{ route('admin.stall.counter') }}" class="d-flex align-items-center gap-2">
                        <select name="event_id" class="form-select form-select-sm" onchange="this.form.submit()" style="min-width: 240px;" data-searchable-select data-search-placeholder="Search events...">
                            @foreach ($availableEvents as $ev)
                                <option value="{{ $ev->id }}" data-search-text="{{ $ev->name }} {{ $ev->place }} {{ $ev->code }}" {{ $currentEvent && $currentEvent->id === $ev->id ? 'selected' : '' }}>
                                    {{ $ev->name }} ({{ $ev->place }}){{ $ev->is_active ? '' : ' [Ended]' }}
                                </option>
                            @endforeach
                        </select>
                    </form>
                @endif
                <button type="button" class="btn btn-sm btn-outline-primary" id="refreshFeedBtn">
                    <i class="bi bi-arrow-clockwise me-1"></i> Refresh Now
                </button>
            </div>
        </div>
    </div>

    <!-- KPI Row -->
    @php($summary = $eventSummary ?? [])
    @php($topProduct = ($summary['best_selling_products'][0] ?? null))
    <div class="row g-2 mb-2">
        <div class="col-6 col-md-4 col-xl-3">
            <div class="kpi-card">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="kpi-label">Total Orders</div>
                        <div class="kpi-value mt-1" id="kpiTotalOrders">{{ number_format($summary['total_orders'] ?? 0) }}</div>
                    </div>
                    <div class="kpi-icon bg-info-subtle text-info"><i class="bi bi-bag-check"></i></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl-3">
            <div class="kpi-card">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="kpi-label">Today's Orders</div>
                        <div class="kpi-value mt-1" id="kpiTodaysOrders">{{ number_format($summary['todays_orders'] ?? 0) }}</div>
                    </div>
                    <div class="kpi-icon bg-primary-subtle text-primary"><i class="bi bi-calendar-day"></i></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl-3">
            <div class="kpi-card">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="kpi-label">Paid Orders</div>
                        <div class="kpi-value mt-1 text-success" id="kpiPaidOrders">{{ number_format($summary['paid_orders'] ?? 0) }}</div>
                    </div>
                    <div class="kpi-icon bg-success-subtle text-success"><i class="bi bi-check2-circle"></i></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl-3">
            <div class="kpi-card">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="kpi-label">Pending / Unpaid</div>
                        <div class="kpi-value mt-1 text-warning" id="kpiPendingOrders">{{ number_format($summary['pending_orders'] ?? 0) }}</div>
                    </div>
                    <div class="kpi-icon bg-warning-subtle text-warning"><i class="bi bi-hourglass-split"></i></div>
                </div>
            </div>
        </div>

        <div class="col-6 col-md-4 col-xl-3">
            <div class="kpi-card">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="kpi-label">Total Sales</div>
                        <div class="kpi-value mt-1 text-success" id="kpiTotalSales">{{ $currencySymbol }}{{ number_format((float) ($summary['total_sales'] ?? 0), 2) }}</div>
                    </div>
                    <div class="kpi-icon bg-success-subtle text-success"><i class="bi bi-currency-rupee"></i></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl-3">
            <div class="kpi-card">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="kpi-label">Today's Sales</div>
                        <div class="kpi-value mt-1 text-info" id="kpiTodaysSales">{{ $currencySymbol }}{{ number_format((float) ($summary['todays_sales'] ?? 0), 2) }}</div>
                    </div>
                    <div class="kpi-icon bg-info-subtle text-info"><i class="bi bi-cash-coin"></i></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl-3">
            <div class="kpi-card">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="kpi-label">Today's Tokens</div>
                        <div class="kpi-value mt-1 text-primary" id="kpiTotalToday">0</div>
                    </div>
                    <div class="kpi-icon bg-primary-subtle text-primary"><i class="bi bi-ticket-perforated"></i></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl-3">
            <div class="kpi-card">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="kpi-label">Paid Tokens (Today)</div>
                        <div class="kpi-value mt-1 text-success" id="kpiPaidToday">0</div>
                    </div>
                    <div class="kpi-icon bg-success-subtle text-success"><i class="bi bi-trophy"></i></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Top Product, Payment Overview & Highest-Selling Products -->
    <div class="row g-2">
        <div class="col-lg-5">
            <div class="saas-card h-100">
                <div class="saas-card-header">
                    <h3 class="h6 fw-bold mb-0">Event Highlights &amp; Payments</h3>
                    <a href="{{ route('admin.orders.index', ['event_id' => $currentEvent->id]) }}" class="small text-decoration-none fw-medium">View Orders</a>
                </div>
                <div class="saas-card-body">
                    <div class="border rounded-3 p-3 mb-2 bg-light-subtle">
                        <div class="d-flex justify-content-between align-items-start gap-2">
                            <div>
                                <div class="small text-secondary fw-medium">Highest-Selling Product</div>
                                <div class="fw-bold fs-6 mt-1" id="topProductName">
                                    {{ $topProduct['product_name'] ?? 'No sales recorded yet' }}
                                </div>
                                <div class="small text-secondary mt-1" id="topProductMeta">
                                    @if ($topProduct)
                                        {{ number_format($topProduct['total_qty']) }} sold &bull; {{ $currencySymbol }}{{ number_format($topProduct['revenue'], 2) }} revenue
                                    @else
                                        Waiting for paid orders
                                    @endif
                                </div>
                            </div>
                            <span class="badge-soft badge-soft-success"><i class="bi bi-award me-1"></i>#1 Top</span>
                        </div>
                    </div>

                    <div class="border rounded-3 p-2 px-3 mb-2 d-flex justify-content-between align-items-center bg-light-subtle">
                        <span class="small fw-medium text-secondary">Average Order Value</span>
                        <span class="fw-bold text-primary" id="kpiAvgOrderValue">{{ $currencySymbol }}{{ number_format((float) ($summary['avg_order_value'] ?? 0), 2) }}</span>
                    </div>

                    <div class="small text-secondary fw-medium mb-2">Payment Status Overview</div>
                    <div class="row g-2">
                        @foreach (\App\Models\Order::PAYMENT_STATUSES as $statusKey => $statusLabel)
                            @php($cnt = $summary['payment_status_overview'][$statusKey] ?? 0)
                            <div class="col-6">
                                <div class="border rounded-3 p-2 px-3 d-flex justify-content-between align-items-center bg-light-subtle">
                                    <span class="small fw-medium text-secondary">{{ $statusLabel }}</span>
                                    <span class="fw-bold" id="payStatus_{{ $statusKey }}">{{ $cnt }}</span>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-7">
            <div class="saas-card h-100">
                <div class="saas-card-header">
                    <h3 class="h6 fw-bold mb-0">Highest-Selling Products</h3>
                    <a href="{{ route('admin.analytics.sales', ['event_id' => $currentEvent->id]) }}" class="small text-decoration-none fw-medium">Sales Report</a>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead>
                            <tr>
                                <th>Product</th>
                                <th class="text-end">Qty Sold</th>
                                <th class="text-end">GST</th>
                                <th class="text-end">Revenue</th>
                            </tr>
                        </thead>
                        <tbody id="bestSellingBody">
                            @forelse (($summary['best_selling_products'] ?? []) as $index => $item)
                                <tr>
                                    <td class="fw-medium">
                                        {{ $item['product_name'] }}
                                        @if ($index === 0)
                                            <span class="badge-soft badge-soft-success ms-1">Top</span>
                                        @endif
                                    </td>
                                    <td class="text-end">{{ number_format($item['total_qty']) }}</td>
                                    <td class="text-end text-secondary">{{ $currencySymbol }}{{ number_format((float) $item['gst_collected'], 2) }}</td>
                                    <td class="text-end fw-semibold">{{ $currencySymbol }}{{ number_format((float) $item['revenue'], 2) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="text-center text-secondary py-4">No product sales recorded yet for this event.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Stall Menu Products & Stock Availability -->
    <div class="saas-card mt-2">
        <div class="saas-card-header flex-wrap gap-2">
            <div>
                <h3 class="h6 fw-bold mb-0"><i class="bi bi-box-seam me-1 text-primary"></i> Stall Menu Stock ({{ $eventProducts->count() }})</h3>
                <div class="text-secondary" style="font-size: 0.76rem;">
                    Mark an item Out of Stock to immediately block QR purchases at this stall.
                </div>
            </div>
            @if (! $isStallHandler)
                <a href="{{ route('admin.events.edit', $currentEvent) }}" class="small text-decoration-none fw-medium">Edit Event Products</a>
            @endif
        </div>
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th>Product</th>
                        <th>Price</th>
                        <th>Stock Status</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($eventProducts as $product)
                        @php($isEventInStock = ($product->pivot->stock_status ?? \App\Models\Product::STOCK_IN_STOCK) === \App\Models\Product::STOCK_IN_STOCK)
                        <tr>
                            <td class="fw-medium">{{ $product->name }}</td>
                            <td>{{ $currencySymbol }}{{ number_format((float) $product->price, 2) }}</td>
                            <td>
                                <form method="POST" action="{{ route('admin.stall.products.toggle-stock', [$currentEvent, $product]) }}" class="d-inline">
                                    @csrf
                                    @method('PATCH')
                                    @if ($isEventInStock)
                                        <button type="submit" class="badge-soft badge-soft-success border-0" title="Click to mark Out of Stock">
                                            <i class="bi bi-check-circle-fill"></i> In Stock
                                        </button>
                                    @else
                                        <button type="submit" class="badge-soft badge-soft-danger border-0" title="Click to mark In Stock">
                                            <i class="bi bi-x-circle-fill"></i> Out of Stock
                                        </button>
                                    @endif
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="3" class="text-center text-secondary py-4">
                                No products assigned to this stall yet.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endif
@endsection

@push('scripts')
@if ($currentEvent)
<script>
document.addEventListener('DOMContentLoaded', function () {
    const feedUrl = @json(route('admin.stall.feed', ['event_id' => $currentEvent->id]));
    const currencySymbol = @json($currencySymbol);
    const paymentStatuses = @json(array_keys(\App\Models\Order::PAYMENT_STATUSES));
    const bestSellingBody = document.getElementById('bestSellingBody');

    function esc(str) {
        return String(str ?? '').replace(/[&<>"']/g, function (m) {
            return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m];
        });
    }

    function fmtInt(n) {
        return Number(n || 0).toLocaleString();
    }

    function fmtMoney(n) {
        return currencySymbol + Number(n || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function renderSummary(summary) {
        if (!summary) return;
        document.getElementById('kpiTotalOrders').textContent = fmtInt(summary.total_orders);
        document.getElementById('kpiTodaysOrders').textContent = fmtInt(summary.todays_orders);
        document.getElementById('kpiPaidOrders').textContent = fmtInt(summary.paid_orders);
        document.getElementById('kpiPendingOrders').textContent = fmtInt(summary.pending_orders);
        document.getElementById('kpiTotalSales').textContent = fmtMoney(summary.total_sales);
        document.getElementById('kpiTodaysSales').textContent = fmtMoney(summary.todays_sales);
        document.getElementById('kpiAvgOrderValue').textContent = fmtMoney(summary.avg_order_value);

        const overview = summary.payment_status_overview || {};
        paymentStatuses.forEach(function (key) {
            const el = document.getElementById('payStatus_' + key);
            if (el) el.textContent = fmtInt(overview[key] || 0);
        });

        const products = summary.best_selling_products || [];
        const topNameEl = document.getElementById('topProductName');
        const topMetaEl = document.getElementById('topProductMeta');
        if (products.length) {
            const top = products[0];
            topNameEl.textContent = top.product_name;
            topMetaEl.textContent = fmtInt(top.total_qty) + ' sold • ' + fmtMoney(top.revenue) + ' revenue';
            bestSellingBody.innerHTML = products.map(function (item, idx) {
                const topBadge = idx === 0 ? '<span class="badge-soft badge-soft-success ms-1">Top</span>' : '';
                return `
                    <tr>
                        <td class="fw-medium">${esc(item.product_name)}${topBadge}</td>
                        <td class="text-end">${fmtInt(item.total_qty)}</td>
                        <td class="text-end text-secondary">${esc(fmtMoney(item.gst_collected))}</td>
                        <td class="text-end fw-semibold">${esc(fmtMoney(item.revenue))}</td>
                    </tr>
                `;
            }).join('');
        } else {
            topNameEl.textContent = 'No sales recorded yet';
            topMetaEl.textContent = 'Waiting for paid orders';
            bestSellingBody.innerHTML = '<tr><td colspan="4" class="text-center text-secondary py-4">No product sales recorded yet for this event.</td></tr>';
        }
    }

    async function loadFeed() {
        try {
            const res = await fetch(feedUrl, { headers: { 'Accept': 'application/json' } });
            if (!res.ok) return;
            const data = await res.json();

            document.getElementById('kpiTotalToday').textContent = fmtInt(data.counts.total_today);
            document.getElementById('kpiPaidToday').textContent = fmtInt(data.counts.paid_today);

            renderSummary(data.summary);
        } catch (e) {
            // Silent retry on next poll
        }
    }

    document.getElementById('refreshFeedBtn')?.addEventListener('click', function () {
        loadFeed();
    });

    loadFeed();
    setInterval(loadFeed, 4000);
});
</script>
@endif
@endpush
