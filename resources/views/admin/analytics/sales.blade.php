@extends('admin.layouts.app')

@section('title', 'Sales Analytics')
@section('page-title', 'Sales Analytics & Reports')
@section('page-subtitle', 'Net revenue from verified payments (accounting for refunds), GST, discounts, and exports')

@section('content')
<!-- Filters -->
<div class="saas-card mb-2">
    <div class="saas-card-body py-3">
        <form method="GET" action="{{ route('admin.analytics.sales') }}" class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label small fw-medium mb-1">Event / City</label>
                <select name="event_id" class="form-select form-select-sm" data-searchable-select data-search-placeholder="Search events...">
                    @if (! $isStallHandler)
                        <option value="" data-search-text="all events combined">All Events (Combined)</option>
                    @endif
                    @foreach ($events as $ev)
                        <option value="{{ $ev->id }}" data-search-text="{{ $ev->name }} {{ $ev->place }} {{ $ev->code ?? '' }}" {{ (string) $selectedEventId === (string) $ev->id ? 'selected' : '' }}>
                            {{ $ev->name }} ({{ $ev->place }})
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-medium mb-1">Start Date</label>
                <input type="date" name="start_date" value="{{ $startDate }}" class="form-control form-control-sm">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-medium mb-1">End Date</label>
                <input type="date" name="end_date" value="{{ $endDate }}" class="form-control form-control-sm">
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-medium mb-1">Payment Status</label>
                <select name="payment_status" class="form-select form-select-sm">
                    <option value="all" {{ $paymentStatus === 'all' ? 'selected' : '' }}>All Statuses</option>
                    @foreach (\App\Models\Payment::STATUSES as $k => $label)
                        <option value="{{ $k }}" {{ $paymentStatus === $k ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-primary">Apply</button>
                <a href="{{ route('admin.analytics.sales') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>
</div>

@php($c = $report['cards'])
<!-- Summary Cards -->
<div class="row g-2 mb-2">
    <div class="col-6 col-md-3">
        <div class="kpi-card">
            <div class="d-flex justify-content-between align-items-start gap-2">
                <div>
                    <div class="kpi-label">Total Revenue (Range)</div>
                    <div class="kpi-value mt-1 text-success">{{ $currencySymbol }}{{ number_format($c['total_revenue'], 2) }}</div>
                </div>
                <div class="kpi-icon bg-success-subtle text-success"><i class="bi bi-cash-stack"></i></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="kpi-card">
            <div class="d-flex justify-content-between align-items-start gap-2">
                <div>
                    <div class="kpi-label">Today's Revenue</div>
                    <div class="kpi-value mt-1">{{ $currencySymbol }}{{ number_format($c['todays_revenue'], 2) }}</div>
                </div>
                <div class="kpi-icon bg-info-subtle text-info"><i class="bi bi-cash-coin"></i></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="kpi-card">
            <div class="d-flex justify-content-between align-items-start gap-2">
                <div>
                    <div class="kpi-label">Weekly Revenue</div>
                    <div class="kpi-value mt-1">{{ $currencySymbol }}{{ number_format($c['weekly_revenue'], 2) }}</div>
                </div>
                <div class="kpi-icon bg-primary-subtle text-primary"><i class="bi bi-calendar-week"></i></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="kpi-card">
            <div class="d-flex justify-content-between align-items-start gap-2">
                <div>
                    <div class="kpi-label">Monthly Revenue</div>
                    <div class="kpi-value mt-1">{{ $currencySymbol }}{{ number_format($c['monthly_revenue'], 2) }}</div>
                </div>
                <div class="kpi-icon bg-primary-subtle text-primary"><i class="bi bi-graph-up"></i></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4">
        <div class="kpi-card">
            <div class="d-flex justify-content-between align-items-start gap-2">
                <div>
                    <div class="kpi-label">Total GST Collected</div>
                    <div class="kpi-value mt-1">{{ $currencySymbol }}{{ number_format($c['total_gst'], 2) }}</div>
                </div>
                <div class="kpi-icon bg-warning-subtle text-warning"><i class="bi bi-receipt"></i></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4">
        <div class="kpi-card">
            <div class="d-flex justify-content-between align-items-start gap-2">
                <div>
                    <div class="kpi-label">Total Discounts</div>
                    <div class="kpi-value mt-1 text-danger">{{ $currencySymbol }}{{ number_format($c['total_discounts'], 2) }}</div>
                </div>
                <div class="kpi-icon bg-danger-subtle text-danger"><i class="bi bi-tag"></i></div>
            </div>
        </div>
    </div>
    <div class="col-12 col-md-4">
        <div class="kpi-card">
            <div class="d-flex justify-content-between align-items-start gap-2">
                <div>
                    <div class="kpi-label">Average Order Value</div>
                    <div class="kpi-value mt-1 text-primary">{{ $currencySymbol }}{{ number_format($c['avg_order_value'], 2) }}</div>
                </div>
                <div class="kpi-icon bg-primary-subtle text-primary"><i class="bi bi-calculator"></i></div>
            </div>
        </div>
    </div>
</div>

<!-- Charts -->
<div class="row g-2 mb-2">
    <div class="col-lg-6">
        <div class="saas-card h-100">
            <div class="saas-card-header"><h3 class="h6 fw-bold mb-0">Daily Sales Chart</h3></div>
            <div class="saas-card-body"><canvas id="salesDailyChart" height="145"></canvas></div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="saas-card h-100">
            <div class="saas-card-header"><h3 class="h6 fw-bold mb-0">Weekly Sales Chart</h3></div>
            <div class="saas-card-body"><canvas id="salesWeeklyChart" height="145"></canvas></div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="saas-card h-100">
            <div class="saas-card-header"><h3 class="h6 fw-bold mb-0">Monthly Sales Chart</h3></div>
            <div class="saas-card-body"><canvas id="salesMonthlyChart" height="145"></canvas></div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="saas-card h-100">
            <div class="saas-card-header"><h3 class="h6 fw-bold mb-0">Product-wise Sales</h3></div>
            <div class="saas-card-body"><canvas id="salesProductChart" height="145"></canvas></div>
        </div>
    </div>
</div>

<!-- Best-Selling Products & Sales Report Table -->
<div class="row g-2">
    <div class="col-lg-4">
        <div class="saas-card h-100">
            <div class="saas-card-header"><h3 class="h6 fw-bold mb-0">Best-Selling Products</h3></div>
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead><tr><th>Product</th><th class="text-end">Qty</th><th class="text-end">Revenue</th></tr></thead>
                    <tbody>
                        @forelse ($report['best_selling_products'] as $bp)
                            <tr>
                                <td class="small fw-medium">{{ $bp->product_name }}</td>
                                <td class="text-end small">{{ number_format($bp->total_qty) }}</td>
                                <td class="text-end small fw-bold">{{ $currencySymbol }}{{ number_format((float) $bp->revenue, 2) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="text-center text-secondary py-4">No product sales in range.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="saas-card h-100">
            <div class="saas-card-header flex-wrap gap-2">
                <div>
                    <h3 class="h6 fw-bold mb-0">Sales Report Table</h3>
                    <span class="small text-secondary">{{ $report['sales_rows']->count() }} record(s)</span>
                </div>
                <div class="d-flex gap-2">
                    <a href="{{ route('admin.analytics.sales.export', ['event_id' => $selectedEventId, 'start_date' => $startDate, 'end_date' => $endDate, 'payment_status' => $paymentStatus, 'format' => 'csv']) }}" class="btn btn-sm btn-outline-dark">
                        <i class="bi bi-filetype-csv me-1"></i> Export CSV
                    </a>
                    <a href="{{ route('admin.analytics.sales.export', ['event_id' => $selectedEventId, 'start_date' => $startDate, 'end_date' => $endDate, 'payment_status' => $paymentStatus, 'format' => 'xlsx']) }}" class="btn btn-sm btn-success">
                        <i class="bi bi-file-earmark-excel me-1"></i> Export Excel
                    </a>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th>Order #</th>
                            <th>Customer</th>
                            <th class="text-end">Gross</th>
                            <th class="text-end">Refunded</th>
                            <th class="text-end">Net Revenue</th>
                            <th>Method</th>
                            <th>Status</th>
                            <th>Date</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($report['sales_rows'] as $row)
                            <tr>
                                <td><a href="{{ route('admin.orders.show', $row->order) }}" class="fw-semibold text-decoration-none">{{ $row->order->order_number }}</a></td>
                                <td class="small">{{ $row->order->customer_name }}</td>
                                <td class="text-end small">{{ $currencySymbol }}{{ number_format((float) $row->amount, 2) }}</td>
                                <td class="text-end small text-danger">{{ $currencySymbol }}{{ number_format((float) $row->refunded_amount, 2) }}</td>
                                <td class="text-end fw-bold">{{ $currencySymbol }}{{ number_format($row->netAmount(), 2) }}</td>
                                <td class="text-uppercase small text-secondary">{{ $row->payment_method ?? '—' }}</td>
                                <td><span class="badge-soft {{ $row->statusBadgeClass() }}">{{ ucfirst($row->status) }}</span></td>
                                <td class="small text-secondary text-nowrap">{{ ($row->payment_date ?? $row->created_at)->format('d M Y') }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="text-center text-secondary py-4">No sales records found for this filter.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    const ch = @json($report['charts']);

    new Chart(document.getElementById('salesDailyChart'), {
        type: 'line',
        data: { labels: ch.daily_labels, datasets: [{ label: 'Revenue', data: ch.daily_sales, borderColor: '#10b981', backgroundColor: 'rgba(16,185,129,0.12)', fill: true, tension: 0.3 }] },
        options: { responsive: true, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true } } }
    });

    new Chart(document.getElementById('salesWeeklyChart'), {
        type: 'bar',
        data: { labels: ch.weekly_labels, datasets: [{ label: 'Revenue', data: ch.weekly_sales, backgroundColor: '#4f46e5', borderRadius: 6 }] },
        options: { responsive: true, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true } } }
    });

    new Chart(document.getElementById('salesMonthlyChart'), {
        type: 'bar',
        data: { labels: ch.monthly_labels, datasets: [{ label: 'Revenue', data: ch.monthly_sales, backgroundColor: '#0ea5e9', borderRadius: 6 }] },
        options: { responsive: true, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true } } }
    });

    new Chart(document.getElementById('salesProductChart'), {
        type: 'bar',
        data: { labels: ch.product_labels, datasets: [{ label: 'Product Revenue', data: ch.product_sales, backgroundColor: '#8b5cf6', borderRadius: 6 }] },
        options: { indexAxis: 'y', responsive: true, plugins: { legend: { display: false } }, scales: { x: { beginAtZero: true } } }
    });
})();
</script>
@endpush
