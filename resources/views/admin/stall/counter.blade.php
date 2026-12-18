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

    <!-- Stall Auto-Print Station Strip -->
    @php
        $effectiveDriver = $printerConfig['driver'] ?? $currentEvent->printer_mode;
        $configuredDriver = $printerConfig['configured_driver'] ?? $effectiveDriver;
        $effectiveAutoPrint = (bool) ($printerConfig['auto_print'] ?? $currentEvent->printer_auto_print);
        $isSpotPull = (bool) ($usesSpotPull ?? ($effectiveDriver === 'stall_browser'));
        $isBrowserAutoPrint = (bool) ($usesBrowserAutoPrint ?? false);
        $isDirectPrinter = ! $isSpotPull && in_array($effectiveDriver, ['windows_usb', 'network'], true);
        $isWindowsFallback = ! ($directWindowsSupported ?? false) && in_array($configuredDriver, ['auto', 'windows_usb'], true);
        $agentOnline = (bool) ($printerDiagnostics['agent_online'] ?? false);
        $paperMm = (int) ($printerConfig['paper_width'] ?? $currentEvent->printer_paper_width ?: 80);
        $displayPrinterName = ($printerConfig['printer_name'] ?? '') !== ''
            ? $printerConfig['printer_name']
            : ($effectiveDriver === 'windows_usb' ? 'POS-80C' : ($currentEvent->name . ' Counter'));
        $connectorDownloadUrl = route('admin.stall.print-agent.download', ['event_id' => $currentEvent->id]);
    @endphp
    <div class="saas-card mb-2">
        <div class="saas-card-body py-2 px-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <span class="badge-soft {{ $agentOnline ? 'badge-soft-success' : ($isDirectPrinter ? 'badge-soft-success' : ($isBrowserAutoPrint ? 'badge-soft-info' : ($isWindowsFallback ? 'badge-soft-warning' : 'badge-soft-secondary'))) }}" id="counterPrintStatusBadge">
                    <i class="bi bi-printer-fill me-1"></i>
                    @if ($isWindowsFallback && $agentOnline)
                        Silent Print Connector Online
                    @elseif ($isBrowserAutoPrint)
                        Browser Print Fallback
                    @elseif ($isDirectPrinter && $effectiveDriver === 'windows_usb')
                        {{ $effectiveAutoPrint ? 'Direct USB Auto-Print (No Browser)' : 'Direct USB Printer (Manual)' }}
                    @elseif ($effectiveDriver === 'network')
                        {{ $effectiveAutoPrint ? 'Direct Network Auto-Print' : 'Direct Network Printer' }}
                    @elseif ($isWindowsFallback)
                        Print Connector Offline
                    @else
                        {{ \App\Models\Event::PRINTER_MODES[$configuredDriver] ?? 'Printer Configured' }}
                    @endif
                </span>
                <span class="small text-secondary">
                    <strong class="text-dark">{{ $displayPrinterName }}</strong>
                    &bull; {{ $paperMm }}mm Thermal
                    @if ($isDirectPrinter && $effectiveDriver === 'windows_usb')
                        <span class="badge-soft badge-soft-info ms-1">Direct USB ESC/POS</span>
                    @elseif ($isWindowsFallback && $agentOnline)
                        <span class="badge-soft badge-soft-success ms-1">Zero-Popup Silent Print</span>
                    @elseif ($isWindowsFallback)
                        <a href="{{ $connectorDownloadUrl }}" class="badge-soft badge-soft-primary text-decoration-none ms-1">
                            <i class="bi bi-download me-1"></i>Get Silent Connector
                        </a>
                    @endif
                </span>
                <span class="badge-soft badge-soft-warning d-none" id="counterPendingPrintsBadge">0 Pending</span>
            </div>

            <div class="d-flex align-items-center gap-2 flex-wrap">
                @if ($isBrowserAutoPrint)
                    <div class="form-check form-switch mb-0 me-1">
                        <input class="form-check-input" type="checkbox" id="counterAutoPrintToggle" checked>
                        <label class="form-check-label small fw-medium" for="counterAutoPrintToggle">Browser Fallback Active</label>
                    </div>
                @endif
                <form method="POST" action="{{ route('admin.stall.print-test', ['event_id' => $currentEvent->id]) }}" class="d-inline">
                    @csrf
                    <button type="submit" class="btn btn-sm btn-outline-success">
                        <i class="bi bi-printer me-1"></i> Test Print
                    </button>
                </form>
                @if ($isStallHandler)
                    <a href="{{ route('admin.stall.logs') }}" class="btn btn-sm btn-outline-primary">
                        <i class="bi bi-journal-text me-1"></i> Print Logs
                    </a>
                @endif
                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#silentPrintHelpModal">
                    <i class="bi bi-gear me-1"></i> Printer Setup
                </button>
            </div>
        </div>
    </div>

    <!-- KPI Row -->
    @php
        $summary = $eventSummary ?? [];
        $topProduct = $summary['best_selling_products'][0] ?? null;
    @endphp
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
                            @php
                                $cnt = $summary['payment_status_overview'][$statusKey] ?? 0;
                            @endphp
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
                    @if (auth()->user()?->isStrictSuperAdmin())
                        <a href="{{ route('admin.analytics.sales', ['event_id' => $currentEvent->id]) }}" class="small text-decoration-none fw-medium">Sales Report</a>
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

    <!-- Live Tokens & Print Job Queue -->
    <div class="row g-2 mt-2">
        <div class="col-lg-7">
            <div class="saas-card h-100">
                <div class="saas-card-header">
                    <div>
                        <h3 class="h6 fw-bold mb-0"><i class="bi bi-ticket-perforated me-1 text-primary"></i> Today's Live Tokens</h3>
                        <div class="text-secondary" style="font-size: 0.76rem;">New paid orders appear automatically and queue for thermal printing.</div>
                    </div>
                    <a href="{{ route('admin.tokens.index', ['event_id' => $currentEvent->id]) }}" class="small text-decoration-none fw-medium">All Tokens</a>
                </div>
                <div class="table-responsive" style="max-height: 360px; overflow-y: auto;">
                    <table class="table table-hover mb-0">
                        <thead class="sticky-top bg-white">
                            <tr>
                                <th>Token</th>
                                <th>Order &amp; Customer</th>
                                <th>Items</th>
                                <th>Print Status</th>
                                <th class="text-end">Action</th>
                            </tr>
                        </thead>
                        <tbody id="liveTokensBody">
                            <tr><td colspan="5" class="text-center text-secondary py-4">Loading today's tokens...</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="saas-card h-100">
                <div class="saas-card-header">
                    <div>
                        <h3 class="h6 fw-bold mb-0"><i class="bi bi-printer me-1 text-primary"></i> Print Job Queue</h3>
                        <div class="text-secondary" style="font-size: 0.76rem;">Recent token print dispatches for {{ $currentEvent->name }}.</div>
                    </div>
                </div>
                <div class="table-responsive" style="max-height: 360px; overflow-y: auto;">
                    <table class="table table-hover mb-0">
                        <thead class="sticky-top bg-white">
                            <tr>
                                <th>Token</th>
                                <th>Status</th>
                                <th>Time</th>
                                <th class="text-end">Action</th>
                            </tr>
                        </thead>
                        <tbody id="printJobsBody">
                            <tr><td colspan="4" class="text-center text-secondary py-4">Loading print queue...</td></tr>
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
            @else
                <a href="{{ route('admin.stall.products.index') }}" class="small text-decoration-none fw-medium">Manage Stock</a>
            @endif
        </div>
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th>Product</th>
                        <th>Price</th>
                        <th>Stock Status</th>
                        <th class="text-end">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($eventProducts as $product)
                        @php
                            $isEventInStock = ($product->pivot->stock_status ?? \App\Models\Product::STOCK_IN_STOCK) === \App\Models\Product::STOCK_IN_STOCK;
                            $nextLabel = $isEventInStock ? 'Out of Stock' : 'In Stock';
                        @endphp
                        <tr>
                            <td class="fw-medium">{{ $product->name }}</td>
                            <td>{{ $currencySymbol }}{{ number_format((float) $product->price, 2) }}</td>
                            <td>
                                @if ($isEventInStock)
                                    <span class="badge-soft badge-soft-success">
                                        <i class="bi bi-check-circle-fill"></i> In Stock
                                    </span>
                                @else
                                    <span class="badge-soft badge-soft-danger">
                                        <i class="bi bi-x-circle-fill"></i> Out of Stock
                                    </span>
                                @endif
                            </td>
                            <td class="text-end">
                                <form
                                    method="POST"
                                    action="{{ route('admin.stall.products.toggle-stock', [$currentEvent, $product]) }}"
                                    class="d-inline"
                                    data-confirm="Are you sure you want to mark '{{ $product->name }}' as {{ $nextLabel }} for '{{ $currentEvent->name }}'?"
                                    data-confirm-title="Update Stock Status"
                                    data-confirm-btn="Mark {{ $nextLabel }}"
                                    data-confirm-btn-class="{{ $isEventInStock ? 'btn-danger' : 'btn-success' }}"
                                >
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="btn btn-sm btn-icon btn-outline-primary" title="Update stock to {{ $nextLabel }}" aria-label="Update stock status for {{ $product->name }}">
                                        <i class="bi bi-arrow-repeat"></i>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="text-center text-secondary py-4">
                                No products assigned to this stall yet.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endif

@if ($currentEvent)
@php
    $liveServerUrl = rtrim(url('/'), '/');
    $agentPrinterArg = trim((string) ($printerConfig['printer_name'] ?? $currentEvent->printer_name ?? ''));
    $agentLaunchCmd = 'scripts\\launch-stall-print-agent.bat "' . $liveServerUrl . '" "' . $currentEvent->code . '" "' . ($stallPrintAgentKey ?? '') . '"'
        . ($agentPrinterArg !== '' ? ' "' . $agentPrinterArg . '"' : '');
    $agentSilentCmd = 'wscript.exe scripts\\start-stall-print-agent-silent.vbs "' . $liveServerUrl . '" "' . $currentEvent->code . '" "' . ($stallPrintAgentKey ?? '') . '"'
        . ($agentPrinterArg !== '' ? ' "' . $agentPrinterArg . '"' : '');
@endphp
<!-- Silent Print Setup Modal -->
<div class="modal fade" id="silentPrintHelpModal" tabindex="-1" aria-labelledby="silentPrintHelpModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow">
            <div class="modal-header border-bottom">
                <h5 class="modal-title h6 fw-bold" id="silentPrintHelpModalLabel">
                    <i class="bi bi-printer me-1 text-primary"></i> Thermal Printer Setup ({{ $displayPrinterName }})
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body small">
                @if ($isWindowsFallback)
                    <div class="alert alert-primary bg-primary-subtle border-0 mb-3">
                        <div class="fw-bold text-primary-emphasis mb-1">
                            <i class="bi bi-lightning-charge-fill me-1"></i> Automatic Zero-Popup Direct Printing (No Browser Dialog, No Kiosk Mode)
                        </div>
                        <div class="text-secondary" style="font-size: 0.78rem;">
                            New paid orders print automatically to <strong>{{ $displayPrinterName }}</strong> in ~1 second without any Windows print menu or clicking Print.
                        </div>
                    </div>

                    <div class="border rounded p-3 bg-light mb-3">
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                            <div>
                                <div class="fw-bold text-dark">1-Click Windows Silent Print Connector</div>
                                <div class="text-secondary" style="font-size: 0.76rem;">
                                    Pre-configured for <strong>{{ $currentEvent->name }}</strong> &rarr; <strong>{{ $displayPrinterName }}</strong>.
                                </div>
                            </div>
                            <div class="d-flex align-items-center gap-2 flex-wrap">
                                <a href="{{ $connectorDownloadUrl }}" class="btn btn-sm btn-primary" id="counterDownloadConnectorBtn">
                                    <i class="bi bi-download me-1"></i> Download Print Connector (.zip)
                                </a>
                                <form method="POST" action="{{ route('admin.stall.print-test', ['event_id' => $currentEvent->id]) }}" class="d-inline">
                                    @csrf
                                    <button type="submit" class="btn btn-sm btn-outline-success">
                                        <i class="bi bi-printer me-1"></i> Send Test Print
                                    </button>
                                </form>
                            </div>
                        </div>
                        <ol class="ps-3 mb-2 d-flex flex-column gap-1" style="font-size: 0.78rem;">
                            <li>Download the ZIP on the Windows PC connected to <strong>{{ $displayPrinterName }}</strong>.</li>
                            <li>Extract and double-click <code>Install-and-Start-Printer.bat</code> <strong>once</strong>.</li>
                            <li>It runs silently in the background, auto-starts with Windows, and prints even if Chrome is closed.</li>
                        </ol>
                        <div class="text-secondary" style="font-size: 0.72rem;">
                            Server URL: <code>{{ $liveServerUrl }}</code> &bull; Event Code: <code>{{ $currentEvent->code }}</code> &bull; Agent Key: <code>{{ $stallPrintAgentKey }}</code>
                        </div>
                    </div>
                @elseif ($isBrowserAutoPrint)
                    <div class="alert alert-warning border-0 mb-3">
                        <div class="fw-bold mb-1">Browser Print Fallback is Active</div>
                        <div style="font-size: 0.78rem;">
                            Switch this event's Print Mode to <strong>Smart Auto-Print</strong> and run the 1-Click Silent Print Connector for automatic zero-popup printing.
                        </div>
                    </div>
                @else
                    <p class="text-secondary mb-2">
                        Automatic token printing for <strong>{{ $currentEvent->name }}</strong>:
                    </p>
                    <p class="mb-3">
                        SpotPOS is running directly on Windows and sends raw ESC/POS bytes straight from PHP to <code>{{ $displayPrinterName }}</code> via <code>winspool.drv</code> with no extra setup needed.
                    </p>
                @endif
                <div class="alert alert-light border py-2 mb-0">
                    <strong>Printer:</strong> Configured for <strong>{{ $displayPrinterName }}</strong> &bull; <strong>{{ $paperMm }}mm</strong> thermal roll.
                </div>
            </div>
            <div class="modal-footer border-top">
                <button type="button" class="btn btn-sm btn-primary" data-bs-dismiss="modal">Got It</button>
            </div>
        </div>
    </div>
</div>
@endif
@endsection

@push('scripts')
@if ($currentEvent)
@php
    $counterEventConfig = [
        'event_id' => $currentEvent->id,
        'event_name' => $currentEvent->name,
        'event_code' => $currentEvent->code,
        'printer_name' => $displayPrinterName,
        'paper_width' => $paperMm,
        'queue_url' => route('admin.stall.print-queue', ['event_id' => $currentEvent->id]),
        'auto_print' => $isBrowserAutoPrint,
    ];
    $counterFeedUrl = route('admin.stall.feed', ['event_id' => $currentEvent->id]);
    $counterQueueUrl = route('admin.stall.print-queue', ['event_id' => $currentEvent->id]);
    $counterPaymentStatusKeys = array_keys(\App\Models\Order::PAYMENT_STATUSES);
@endphp
<script>
document.addEventListener('DOMContentLoaded', function () {
    const feedUrl = @json($counterFeedUrl);
    const queueUrl = @json($counterQueueUrl);
    const eventConfig = @json($counterEventConfig);
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const currencySymbol = @json($currencySymbol);
    const paymentStatuses = @json($counterPaymentStatusKeys);
    const bestSellingBody = document.getElementById('bestSellingBody');
    const liveTokensBody = document.getElementById('liveTokensBody');
    const printJobsBody = document.getElementById('printJobsBody');
    const autoPrintToggle = document.getElementById('counterAutoPrintToggle');
    const printStatusBadge = document.getElementById('counterPrintStatusBadge');
    const pendingPrintsBadge = document.getElementById('counterPendingPrintsBadge');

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

    function jobBadgeClass(status) {
        if (status === 'success') return 'badge-soft-success';
        if (status === 'failed') return 'badge-soft-danger';
        if (status === 'pending' || status === 'printing') return 'badge-soft-warning';
        return 'badge-soft-secondary';
    }

    function jobStatusLabel(status) {
        if (status === 'success') return 'Printed';
        if (status === 'failed') return 'Failed';
        if (status === 'printing') return 'Printing';
        if (status === 'pending') return 'Pending';
        return status || 'Unknown';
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

    function renderLiveTokens(tokens) {
        if (!liveTokensBody) return;
        const list = Array.isArray(tokens) ? tokens : [];
        if (!list.length) {
            liveTokensBody.innerHTML = '<tr><td colspan="5" class="text-center text-secondary py-4">No tokens issued today for this stall yet.</td></tr>';
            return;
        }

        liveTokensBody.innerHTML = list.map(function (t) {
            const itemsSummary = (t.items || []).map(function (i) {
                return esc(i.name) + ' x' + fmtInt(i.qty);
            }).join(', ');
            const printBadge = Number(t.printed_count || 0) > 0
                ? `<span class="badge-soft badge-soft-success"><i class="bi bi-check2 me-1"></i>Printed (${fmtInt(t.printed_count)})</span>`
                : `<span class="badge-soft badge-soft-warning">Not Printed</span>`;

            return `
                <tr>
                    <td>
                        <button type="button" class="btn btn-link p-0 fw-bold text-primary text-decoration-none" data-token-url="${esc(t.show_url)}" data-token-number="${esc(t.token_number)}">
                            ${esc(t.token_number)}
                        </button>
                        <div class="text-secondary" style="font-size: 0.72rem;">${esc(t.issued_at || '')}</div>
                    </td>
                    <td>
                        <div class="fw-semibold small">${esc(t.order_number || '')}</div>
                        <div class="text-secondary" style="font-size: 0.74rem;">${esc(t.customer_name || '')}</div>
                    </td>
                    <td class="small" style="max-width: 210px;">
                        <div class="text-truncate" title="${esc(itemsSummary)}">${itemsSummary || '—'}</div>
                        <div class="text-secondary" style="font-size: 0.72rem;">
                            ${esc(currencySymbol + (t.total_amount || '0.00'))}
                            ${t.payment_method ? ' &bull; ' + esc(t.payment_method) : ''}
                            ${t.razorpay_payment_id ? ' &bull; <span class="font-monospace">' + esc(t.razorpay_payment_id) + '</span>' : ''}
                        </div>
                    </td>
                    <td>${printBadge}</td>
                    <td class="text-end text-nowrap">
                        <button type="button" class="btn btn-sm btn-outline-primary js-print-token-now" data-print-url="${esc(t.print_url)}" data-receipt-url="${esc(t.receipt_url)}" data-token-label="${esc(t.token_number)}" title="Print Token Receipt">
                            <i class="bi bi-printer me-1"></i>Print
                        </button>
                    </td>
                </tr>
            `;
        }).join('');
    }

    function renderPrintJobs(jobs, pendingCount) {
        if (pendingPrintsBadge) {
            const count = Number(pendingCount || 0);
            pendingPrintsBadge.textContent = count + ' Pending';
            pendingPrintsBadge.classList.toggle('d-none', count <= 0);
        }

        if (!printJobsBody) return;
        const list = Array.isArray(jobs) ? jobs : [];
        if (!list.length) {
            printJobsBody.innerHTML = '<tr><td colspan="4" class="text-center text-secondary py-4">No print jobs queued yet for this stall.</td></tr>';
            return;
        }

        printJobsBody.innerHTML = list.map(function (job) {
            const tokenLabel = job.token_number || job.order_number || ('#' + job.id);
            const timeText = job.printed_at || job.created_at || '';
            const actionButtons = [];

            if (eventConfig.auto_print && job.receipt_url) {
                actionButtons.push(`
                    <button type="button" class="btn btn-sm btn-outline-primary js-job-print-now" data-receipt-url="${esc(job.receipt_url)}" data-ack-url="${esc(job.ack_url)}" data-token-label="${esc(tokenLabel)}" title="Print via Browser Dialog">
                        <i class="bi bi-printer"></i>
                    </button>
                `);
            }
            if (job.status === 'failed' || job.status === 'printing' || (!eventConfig.auto_print && job.status === 'pending')) {
                actionButtons.push(`
                    <button type="button" class="btn btn-sm btn-outline-secondary js-job-retry" data-retry-url="${esc(job.retry_url)}" title="Re-queue for Silent Print">
                        <i class="bi bi-arrow-repeat"></i>
                    </button>
                `);
            }

            return `
                <tr>
                    <td>
                        <div class="fw-semibold small">${esc(tokenLabel)}</div>
                        <div class="text-secondary" style="font-size: 0.72rem;">${esc(job.order_number || '')}</div>
                    </td>
                    <td>
                        <span class="badge-soft ${jobBadgeClass(job.status)}">${esc(jobStatusLabel(job.status))}</span>
                        ${job.error_message ? `<div class="text-danger text-truncate" style="max-width: 130px; font-size: 0.7rem;" title="${esc(job.error_message)}">${esc(job.error_message)}</div>` : ''}
                    </td>
                    <td class="small text-secondary">${esc(timeText)}</td>
                    <td class="text-end text-nowrap">
                        <div class="d-inline-flex gap-1">${actionButtons.join('')}</div>
                    </td>
                </tr>
            `;
        }).join('');
    }

    async function loadFeed() {
        try {
            const res = await fetch(feedUrl, { headers: { 'Accept': 'application/json' } });
            if (!res.ok) return;
            const data = await res.json();

            document.getElementById('kpiTotalToday').textContent = fmtInt(data.counts.total_today);
            document.getElementById('kpiPaidToday').textContent = fmtInt(data.counts.paid_today);

            renderSummary(data.summary);
            renderLiveTokens(data.tokens);
            renderPrintJobs(data.printer_jobs, data.counts.pending_prints);

            if (data.printer_diagnostics && printStatusBadge) {
                if (data.printer_diagnostics.agent_online) {
                    printStatusBadge.className = 'badge-soft badge-soft-success';
                    printStatusBadge.innerHTML = '<i class="bi bi-printer-fill me-1"></i> Silent Print Connector Online';
                } else if (data.printer_diagnostics.browser_auto_print) {
                    const state = window.SpotPosAutoPrinter?.getState?.();
                    if (!state || !state.isProcessing) {
                        const enabled = window.SpotPosAutoPrinter?.isEnabled?.(eventConfig.event_id) ?? true;
                        printStatusBadge.className = 'badge-soft ' + (enabled ? 'badge-soft-info' : 'badge-soft-secondary');
                        printStatusBadge.innerHTML = '<i class="bi bi-printer-fill me-1"></i> ' + (enabled ? 'Browser Print Fallback' : 'Auto-Print Paused');
                    }
                } else if (data.printer_diagnostics.uses_windows_agent) {
                    printStatusBadge.className = 'badge-soft badge-soft-warning';
                    printStatusBadge.innerHTML = '<i class="bi bi-printer-fill me-1"></i> Print Connector Offline';
                }
            }
        } catch (e) {
            // Silent retry on next poll
        }
    }

    if (window.SpotPosAutoPrinter && eventConfig.auto_print) {
        if (autoPrintToggle) {
            autoPrintToggle.checked = window.SpotPosAutoPrinter.isEnabled(eventConfig.event_id);
            autoPrintToggle.addEventListener('change', function () {
                window.SpotPosAutoPrinter.setEnabled(autoPrintToggle.checked, eventConfig.event_id);
            });
        }
        const currentPrinterState = window.SpotPosAutoPrinter.getState?.()?.config;
        if (!currentPrinterState || currentPrinterState.event_id !== eventConfig.event_id || currentPrinterState.queue_url !== eventConfig.queue_url) {
            window.SpotPosAutoPrinter.configure(eventConfig);
        }
    }

    window.addEventListener('spotpos:autoprint-state', function (e) {
        if (!printStatusBadge || !eventConfig.auto_print) return;
        const state = e.detail?.state;
        const label = e.detail?.label || 'Auto-Print Ready';
        const badgeClass = state === 'printing' ? 'badge-soft-primary'
            : state === 'error' ? 'badge-soft-danger'
            : state === 'paused' ? 'badge-soft-secondary'
            : state === 'standby' ? 'badge-soft-info'
            : 'badge-soft-success';
        printStatusBadge.className = 'badge-soft ' + badgeClass;
        printStatusBadge.innerHTML = '<i class="bi bi-printer-fill me-1"></i> ' + esc(label);
    });

    window.addEventListener('spotpos:print-job-updated', function () {
        loadFeed();
    });

    document.getElementById('refreshFeedBtn')?.addEventListener('click', function () {
        loadFeed();
        window.SpotPosAutoPrinter?.pollNow();
    });

    document.getElementById('pollPrintQueueBtn')?.addEventListener('click', function () {
        window.SpotPosAutoPrinter?.pollNow();
    });

    document.addEventListener('click', async function (e) {
        const tokenBtn = e.target.closest('.js-print-token-now');
        if (tokenBtn) {
            const printUrl = tokenBtn.getAttribute('data-print-url');
            const receiptUrl = tokenBtn.getAttribute('data-receipt-url');
            const label = tokenBtn.getAttribute('data-token-label');

            if (printUrl) {
                tokenBtn.disabled = true;
                try {
                    const res = await fetch(printUrl, {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrfToken,
                        },
                    });
                    const data = await res.json().catch(() => ({}));
                    if (data.browser_auto_print && data.status === 'pending' && window.SpotPosAutoPrinter) {
                        if (window.SpotPosAutoPrinter.isEnabled(eventConfig.event_id)) {
                            window.SpotPosAutoPrinter.pollNow();
                        } else {
                            await window.SpotPosAutoPrinter.printUrlNow(data.receipt_url || receiptUrl, label);
                            if (data.ack_url) {
                                await fetch(data.ack_url, {
                                    method: 'POST',
                                    headers: {
                                        'Content-Type': 'application/json',
                                        'Accept': 'application/json',
                                        'X-CSRF-TOKEN': csrfToken,
                                    },
                                    body: JSON.stringify({ status: 'success' }),
                                });
                            }
                        }
                    } else if (window.SpotPosAutoPrinter && typeof window.SpotPosAutoPrinter.showToast === 'function') {
                        window.SpotPosAutoPrinter.showToast(data.message || (res.ok ? ('Printed ' + label) : 'Print failed'), res.ok ? 'success' : 'danger');
                    }
                    loadFeed();
                } finally {
                    tokenBtn.disabled = false;
                }
                return;
            }

            if (window.SpotPosAutoPrinter) {
                await window.SpotPosAutoPrinter.printUrlNow(receiptUrl, label);
            }
            return;
        }

        const jobPrintBtn = e.target.closest('.js-job-print-now');
        if (jobPrintBtn && window.SpotPosAutoPrinter) {
            const url = jobPrintBtn.getAttribute('data-receipt-url');
            const ackUrl = jobPrintBtn.getAttribute('data-ack-url');
            const label = jobPrintBtn.getAttribute('data-token-label');
            await window.SpotPosAutoPrinter.printUrlNow(url, label);
            if (ackUrl) {
                await fetch(ackUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                    },
                    body: JSON.stringify({ status: 'success' }),
                });
                loadFeed();
            }
            return;
        }

        const retryBtn = e.target.closest('.js-job-retry');
        if (retryBtn) {
            const retryUrl = retryBtn.getAttribute('data-retry-url');
            if (!retryUrl) return;
            await fetch(retryUrl, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
            });
            loadFeed();
            window.SpotPosAutoPrinter?.pollNow();
        }
    });

    loadFeed();
    setInterval(loadFeed, 4000);
});
</script>
@endif
@endpush
