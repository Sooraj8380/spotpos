@extends('admin.layouts.app')

@section('title', 'Order Analytics')
@section('page-title', 'Order Analytics')
@section('page-subtitle', 'Dynamic order volume trends, status breakdown, and peak ordering hours')

@section('content')
<!-- Date Range Filter -->
<div class="saas-card mb-2">
    <div class="saas-card-body py-3">
        <form method="GET" action="{{ route('admin.analytics.orders') }}" class="row g-2 align-items-end">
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
            <div class="col-md-3">
                <label class="form-label small fw-medium mb-1">Start Date</label>
                <input type="date" name="start_date" value="{{ $startDate }}" class="form-control form-control-sm">
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-medium mb-1">End Date</label>
                <input type="date" name="end_date" value="{{ $endDate }}" class="form-control form-control-sm">
            </div>
            <div class="col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-primary">Apply Range</button>
                <a href="{{ route('admin.analytics.orders') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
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
                    <div class="kpi-label">Total Orders (Range)</div>
                    <div class="kpi-value mt-1">{{ number_format($c['total_orders']) }}</div>
                </div>
                <div class="kpi-icon bg-info-subtle text-info"><i class="bi bi-bag-check"></i></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="kpi-card">
            <div class="d-flex justify-content-between align-items-start gap-2">
                <div>
                    <div class="kpi-label">Today's Orders</div>
                    <div class="kpi-value mt-1">{{ number_format($c['todays_orders']) }}</div>
                </div>
                <div class="kpi-icon bg-primary-subtle text-primary"><i class="bi bi-calendar-day"></i></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="kpi-card">
            <div class="d-flex justify-content-between align-items-start gap-2">
                <div>
                    <div class="kpi-label">Weekly Orders</div>
                    <div class="kpi-value mt-1">{{ number_format($c['weekly_orders']) }}</div>
                </div>
                <div class="kpi-icon bg-info-subtle text-info"><i class="bi bi-calendar-week"></i></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="kpi-card">
            <div class="d-flex justify-content-between align-items-start gap-2">
                <div>
                    <div class="kpi-label">Monthly Orders</div>
                    <div class="kpi-value mt-1">{{ number_format($c['monthly_orders']) }}</div>
                </div>
                <div class="kpi-icon bg-primary-subtle text-primary"><i class="bi bi-calendar3"></i></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="kpi-card">
            <div class="d-flex justify-content-between align-items-start gap-2">
                <div>
                    <div class="kpi-label">Payment Pending</div>
                    <div class="kpi-value mt-1 text-warning">{{ number_format($c['pending_orders']) }}</div>
                </div>
                <div class="kpi-icon bg-warning-subtle text-warning"><i class="bi bi-hourglass-split"></i></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="kpi-card">
            <div class="d-flex justify-content-between align-items-start gap-2">
                <div>
                    <div class="kpi-label">Payment Successful</div>
                    <div class="kpi-value mt-1 text-success">{{ number_format($c['completed_orders']) }}</div>
                </div>
                <div class="kpi-icon bg-success-subtle text-success"><i class="bi bi-check2-circle"></i></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="kpi-card">
            <div class="d-flex justify-content-between align-items-start gap-2">
                <div>
                    <div class="kpi-label">Failed / Refunded</div>
                    <div class="kpi-value mt-1 text-danger">{{ number_format($c['cancelled_orders']) }}</div>
                </div>
                <div class="kpi-icon bg-danger-subtle text-danger"><i class="bi bi-x-octagon"></i></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="kpi-card">
            <div class="d-flex justify-content-between align-items-start gap-2">
                <div>
                    <div class="kpi-label">Average Order Value</div>
                    <div class="kpi-value mt-1 text-primary">{{ $currencySymbol }}{{ number_format($c['avg_order_value'], 2) }}</div>
                </div>
                <div class="kpi-icon bg-primary-subtle text-primary"><i class="bi bi-cash-coin"></i></div>
            </div>
        </div>
    </div>
</div>

<!-- 5 Charts -->
<div class="row g-2">
    <div class="col-lg-6">
        <div class="saas-card h-100">
            <div class="saas-card-header"><h3 class="h6 fw-bold mb-0">Daily Order Trends</h3></div>
            <div class="saas-card-body"><canvas id="dailyOrderTrends" height="145"></canvas></div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="saas-card h-100">
            <div class="saas-card-header"><h3 class="h6 fw-bold mb-0">Weekly Order Trends</h3></div>
            <div class="saas-card-body"><canvas id="weeklyOrderTrends" height="145"></canvas></div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="saas-card h-100">
            <div class="saas-card-header"><h3 class="h6 fw-bold mb-0">Monthly Order Trends</h3></div>
            <div class="saas-card-body"><canvas id="monthlyOrderTrends" height="145"></canvas></div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="saas-card h-100">
            <div class="saas-card-header"><h3 class="h6 fw-bold mb-0">Payment Status Distribution</h3></div>
            <div class="saas-card-body d-flex align-items-center justify-content-center">
                <div style="position: relative; width: 100%; max-width: 320px; height: 235px;">
                    <canvas id="orderStatusChart"></canvas>
                </div>
            </div>
        </div>
    </div>
    <div class="col-12">
        <div class="saas-card">
            <div class="saas-card-header"><h3 class="h6 fw-bold mb-0">Peak Ordering Hours (24-Hour Distribution)</h3></div>
            <div class="saas-card-body"><canvas id="peakHoursChart" height="85"></canvas></div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    const ch = @json($report['charts']);

    new Chart(document.getElementById('dailyOrderTrends'), {
        type: 'line',
        data: { labels: ch.daily_labels, datasets: [{ label: 'Orders', data: ch.daily_counts, borderColor: '#4f46e5', backgroundColor: 'rgba(79,70,229,0.1)', fill: true, tension: 0.3 }] },
        options: { responsive: true, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, ticks: { stepSize: 1 } } } }
    });

    new Chart(document.getElementById('weeklyOrderTrends'), {
        type: 'bar',
        data: { labels: ch.weekly_labels, datasets: [{ label: 'Orders', data: ch.weekly_counts, backgroundColor: '#0ea5e9', borderRadius: 6 }] },
        options: { responsive: true, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, ticks: { stepSize: 1 } } } }
    });

    new Chart(document.getElementById('monthlyOrderTrends'), {
        type: 'bar',
        data: { labels: ch.monthly_labels, datasets: [{ label: 'Orders', data: ch.monthly_counts, backgroundColor: '#6366f1', borderRadius: 6 }] },
        options: { responsive: true, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, ticks: { stepSize: 1 } } } }
    });

    new Chart(document.getElementById('orderStatusChart'), {
        type: 'doughnut',
        data: {
            labels: ch.status_labels,
            datasets: [{ data: ch.status_data, backgroundColor: ['#10b981', '#f59e0b', '#ef4444', '#64748b'] }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: '62%',
            plugins: {
                legend: {
                    position: 'bottom',
                    labels: {
                        boxWidth: 12,
                        padding: 10,
                        font: { size: 11 }
                    }
                }
            }
        }
    });

    new Chart(document.getElementById('peakHoursChart'), {
        type: 'bar',
        data: { labels: ch.hour_labels, datasets: [{ label: 'Orders', data: ch.hour_counts, backgroundColor: '#10b981', borderRadius: 4 }] },
        options: { responsive: true, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, ticks: { stepSize: 1 } } } }
    });
})();
</script>
@endpush
