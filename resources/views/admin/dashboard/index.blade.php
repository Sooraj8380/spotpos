@extends('admin.layouts.app')

@section('title', 'Dashboard')
@section('page-title', 'Dashboard Overview')
@section('page-subtitle', 'Real-time store performance, orders, and inventory availability')

@section('content')
@php($c = $dashboard['cards'])

<!-- Event Scope Filter / Banner & 10 KPI Summary Cards -->
<div class="saas-card mb-2">
    <div class="saas-card-body p-3">
        <form method="GET" action="{{ route('admin.dashboard') }}" class="row g-2 align-items-center pb-3 mb-3 border-bottom">
            <div class="col-md-6">
                <div class="fw-semibold small">
                    @if ($selectedEvent)
                        <span class="badge-soft badge-soft-primary me-1">{{ $selectedEvent->code }}</span>
                        Showing metrics for <strong>{{ $selectedEvent->name }}</strong> ({{ $selectedEvent->place }})
                    @else
                        Showing combined metrics across <strong>All Events / Cities</strong>
                    @endif
                </div>
            </div>
            <div class="col-md-4">
                <select name="event_id" class="form-select form-select-sm" onchange="this.form.submit()" data-searchable-select data-search-placeholder="Search events...">
                    @if (! $isStallHandler)
                        <option value="" data-search-text="all events combined">All Events (Combined)</option>
                    @endif
                    @foreach ($events as $ev)
                        <option value="{{ $ev->id }}" data-search-text="{{ $ev->name }} {{ $ev->place }} {{ $ev->code }}" {{ (string) $selectedEventId === (string) $ev->id ? 'selected' : '' }}>
                            {{ $ev->name }} ({{ $ev->place }}){{ $ev->is_active ? '' : ' [Ended]' }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-primary flex-fill">Apply</button>
                @if (! $isStallHandler && $selectedEventId)
                    <a href="{{ route('admin.dashboard') }}" class="btn btn-sm btn-outline-secondary">All</a>
                @endif
            </div>
        </form>

        <div class="row g-2">
            <div class="col-6 col-md-4 col-xl-3 col-xxl-2-4">
                <div class="kpi-card kpi-pastel-indigo">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <div class="kpi-label">Total Products</div>
                            <div class="kpi-value mt-1">{{ number_format($c['total_products']) }}</div>
                        </div>
                        <div class="kpi-icon bg-primary-subtle text-primary"><i class="bi bi-box-seam"></i></div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-4 col-xl-3">
                <div class="kpi-card kpi-pastel-emerald">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <div class="kpi-label">In Stock Products</div>
                            <div class="kpi-value mt-1 text-success">{{ number_format($c['in_stock_products']) }}</div>
                        </div>
                        <div class="kpi-icon bg-success-subtle text-success"><i class="bi bi-check2-circle"></i></div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-4 col-xl-3">
                <div class="kpi-card kpi-pastel-coral">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <div class="kpi-label">Out of Stock Products</div>
                            <div class="kpi-value mt-1 text-danger">{{ number_format($c['out_of_stock_products']) }}</div>
                        </div>
                        <div class="kpi-icon bg-danger-subtle text-danger"><i class="bi bi-x-octagon"></i></div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-4 col-xl-3">
                <div class="kpi-card kpi-pastel-aqua">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <div class="kpi-label">Total Orders</div>
                            <div class="kpi-value mt-1">{{ number_format($c['total_orders']) }}</div>
                        </div>
                        <div class="kpi-icon bg-info-subtle text-info"><i class="bi bi-bag-check"></i></div>
                    </div>
                </div>
            </div>

            <div class="col-6 col-md-4 col-xl-3">
                <div class="kpi-card kpi-pastel-sky">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <div class="kpi-label">Today's Orders</div>
                            <div class="kpi-value mt-1">{{ number_format($c['todays_orders']) }}</div>
                        </div>
                        <div class="kpi-icon bg-primary-subtle text-primary"><i class="bi bi-calendar-day"></i></div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-4 col-xl-3">
                <div class="kpi-card kpi-pastel-amber">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <div class="kpi-label">Pending / Unpaid</div>
                            <div class="kpi-value mt-1 text-warning">{{ number_format($c['pending_orders']) }}</div>
                        </div>
                        <div class="kpi-icon bg-warning-subtle text-warning"><i class="bi bi-hourglass-split"></i></div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-4 col-xl-3">
                <div class="kpi-card kpi-pastel-pink">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <div class="kpi-label">Paid Orders</div>
                            <div class="kpi-value mt-1 text-success">{{ number_format($c['completed_orders']) }}</div>
                        </div>
                        <div class="kpi-icon bg-success-subtle text-success"><i class="bi bi-trophy"></i></div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-4 col-xl-3">
                <div class="kpi-card kpi-pastel-lavender">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <div class="kpi-label">Total Sales</div>
                            <div class="kpi-value mt-1">{{ $currencySymbol }}{{ number_format($c['total_sales'], 2) }}</div>
                        </div>
                        <div class="kpi-icon bg-success-subtle text-success"><i class="bi bi-currency-rupee"></i></div>
                    </div>
                </div>
            </div>

            <div class="col-6 col-md-6 col-xl-6">
                <div class="kpi-card kpi-pastel-ocean">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <div class="kpi-label">Today's Sales (Verified)</div>
                            <div class="kpi-value mt-1">{{ $currencySymbol }}{{ number_format($c['todays_sales'], 2) }}</div>
                        </div>
                        <div class="kpi-icon bg-info-subtle text-info"><i class="bi bi-cash-coin"></i></div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-6 col-xl-6">
                <div class="kpi-card kpi-pastel-violet">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <div class="kpi-label">Monthly Sales (Verified)</div>
                            <div class="kpi-value mt-1">{{ $currencySymbol }}{{ number_format($c['monthly_sales'], 2) }}</div>
                        </div>
                        <div class="kpi-icon bg-primary-subtle text-primary"><i class="bi bi-graph-up"></i></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- 4 Dashboard Charts -->
<div class="row g-2 mb-2">
    <div class="col-lg-6">
        <div class="saas-card h-100">
            <div class="saas-card-header">
                <h3 class="h6 fw-bold mb-0">Daily Sales Analytics (Last 14 Days)</h3>
                <span class="badge-soft badge-soft-success">Verified Net Revenue</span>
            </div>
            <div class="saas-card-body">
                <canvas id="dailySalesChart" height="145"></canvas>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="saas-card h-100">
            <div class="saas-card-header">
                <h3 class="h6 fw-bold mb-0">Monthly Sales Analytics (12 Months)</h3>
                <span class="badge-soft badge-soft-primary">Monthly Revenue</span>
            </div>
            <div class="saas-card-body">
                <canvas id="monthlySalesChart" height="145"></canvas>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="saas-card h-100">
            <div class="saas-card-header">
                <h3 class="h6 fw-bold mb-0">Order Analytics (Last 14 Days)</h3>
                <span class="badge-soft badge-soft-info">Daily Orders</span>
            </div>
            <div class="saas-card-body">
                <canvas id="orderAnalyticsChart" height="145"></canvas>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="saas-card h-100">
            <div class="saas-card-header">
                <h3 class="h6 fw-bold mb-0">Product-wise Sales Analytics</h3>
                <span class="badge-soft badge-soft-purple">Top Revenue Items</span>
            </div>
            <div class="saas-card-body">
                <div style="height: 230px; position: relative;">
                    <canvas id="productSalesChart"></canvas>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Payment Status Overview & Best Selling Products -->
<div class="row g-2">
    <div class="col-lg-5">
        <div class="saas-card h-100">
            <div class="saas-card-header">
                <h3 class="h6 fw-bold mb-0">Payment Status Overview</h3>
                <a href="{{ route('admin.orders.index') }}" class="small text-decoration-none fw-medium">View All</a>
            </div>
            <div class="saas-card-body">
                <div class="row g-2">
                    @foreach (\App\Models\Order::PAYMENT_STATUSES as $statusKey => $statusLabel)
                        @php($cnt = $dashboard['payment_status_overview'][$statusKey] ?? 0)
                        <div class="col-6">
                            <div class="border rounded-3 p-2 px-3 d-flex justify-content-between align-items-center bg-light-subtle">
                                <span class="small fw-medium text-secondary">{{ $statusLabel }}</span>
                                <span class="fw-bold">{{ $cnt }}</span>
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
                <h3 class="h6 fw-bold mb-0">Best-Selling Products</h3>
                @if (auth()->user()?->isStrictSuperAdmin())
                    <a href="{{ route('admin.analytics.sales') }}" class="small text-decoration-none fw-medium">Sales Report</a>
                @endif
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
                    <tbody>
                        @forelse ($dashboard['best_selling_products'] as $item)
                            <tr>
                                <td class="fw-medium">{{ $item->product_name }}</td>
                                <td class="text-end">{{ number_format($item->total_qty) }}</td>
                                <td class="text-end text-secondary">{{ $currencySymbol }}{{ number_format((float) $item->gst_collected, 2) }}</td>
                                <td class="text-end fw-semibold">{{ $currencySymbol }}{{ number_format((float) $item->revenue, 2) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-center text-secondary py-4">No product sales recorded yet.</td></tr>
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
    const charts = @json($dashboard['charts']);

    new Chart(document.getElementById('dailySalesChart'), {
        type: 'line',
        data: {
            labels: charts.daily_labels,
            datasets: [{
                label: 'Sales',
                data: charts.daily_sales,
                borderColor: '#4f46e5',
                backgroundColor: 'rgba(79, 70, 229, 0.12)',
                fill: true,
                tension: 0.35,
                borderWidth: 2.5,
                pointRadius: 3
            }]
        },
        options: { responsive: true, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true } } }
    });

    new Chart(document.getElementById('monthlySalesChart'), {
        type: 'bar',
        data: {
            labels: charts.monthly_labels,
            datasets: [{
                label: 'Monthly Sales',
                data: charts.monthly_sales,
                backgroundColor: '#6366f1',
                borderRadius: 6
            }]
        },
        options: { responsive: true, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true } } }
    });

    new Chart(document.getElementById('orderAnalyticsChart'), {
        type: 'bar',
        data: {
            labels: charts.daily_labels,
            datasets: [{
                label: 'Orders',
                data: charts.daily_orders,
                backgroundColor: '#0ea5e9',
                borderRadius: 6
            }]
        },
        options: { responsive: true, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, ticks: { stepSize: 1 } } } }
    });

    new Chart(document.getElementById('productSalesChart'), {
        type: 'doughnut',
        data: {
            labels: charts.product_labels,
            datasets: [{
                data: charts.product_sales,
                backgroundColor: ['#4f46e5', '#10b981', '#f59e0b', '#0ea5e9', '#ec4899', '#8b5cf6']
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    position: 'bottom',
                    labels: { boxWidth: 12, padding: 12 }
                }
            }
        }
    });
})();
</script>
@endpush
