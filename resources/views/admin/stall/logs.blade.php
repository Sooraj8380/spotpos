@extends('admin.layouts.app')

@section('title', 'Stall Print Logs')
@section('page-title', $currentEvent ? ($currentEvent->name . ' — Print Pending & Logs') : 'Stall Print Logs')
@section('page-subtitle', $currentEvent ? ($currentEvent->place . ' • ' . $currentEvent->code . ' • Pending prints, history, and reason if not printing') : 'Assigned stall print status and diagnostics')

@push('styles')
<style>
    .logs-kpi-clickable {
        cursor: pointer;
        position: relative;
    }

    .logs-kpi-clickable:focus-visible {
        outline: 2px solid var(--primary);
        outline-offset: 2px;
    }

    .logs-kpi-clickable.is-kpi-active[data-kpi-tab="pending"] {
        border-color: #f59e0b;
        box-shadow: 0 0 0 3px rgba(245, 158, 11, 0.14);
    }

    .logs-kpi-clickable.is-kpi-active[data-kpi-tab="failed"] {
        border-color: #ef4444;
        box-shadow: 0 0 0 3px rgba(239, 68, 68, 0.14);
    }

    .logs-kpi-clickable.is-kpi-active[data-kpi-tab="success"] {
        border-color: #22c55e;
        box-shadow: 0 0 0 3px rgba(34, 197, 94, 0.14);
    }

    .logs-live-pill {
        display: inline-flex;
        align-items: center;
        gap: 0.35rem;
        font-size: 0.7rem;
        font-weight: 600;
        color: #15803d;
        background: #dcfce7;
        padding: 0.18rem 0.55rem;
        border-radius: 999px;
    }

    .logs-live-dot {
        width: 6px;
        height: 6px;
        border-radius: 50%;
        background: #16a34a;
        animation: logsPulse 1.8s ease-in-out infinite;
    }

    @keyframes logsPulse {
        0%, 100% { opacity: 1; transform: scale(1); }
        50% { opacity: 0.45; transform: scale(0.8); }
    }

    .logs-search-wrap {
        position: relative;
        min-width: 220px;
        max-width: 300px;
        width: 100%;
    }

    .logs-search-wrap .logs-search-icon {
        position: absolute;
        left: 0.7rem;
        top: 50%;
        transform: translateY(-50%);
        color: #94a3b8;
        font-size: 0.82rem;
        pointer-events: none;
    }

    .logs-search-input {
        padding-left: 2rem;
        padding-right: 1.9rem;
        font-size: 0.8rem;
        border-radius: 8px;
        border-color: var(--border-color);
        background-color: #f8fafc;
    }

    .logs-search-input:focus {
        background-color: #ffffff;
        border-color: #a5b4fc;
        box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.12);
    }

    .logs-search-clear {
        position: absolute;
        right: 0.45rem;
        top: 50%;
        transform: translateY(-50%);
        border: 0;
        background: transparent;
        color: #94a3b8;
        padding: 0.1rem 0.25rem;
        line-height: 1;
        display: none;
    }

    .logs-search-clear.visible {
        display: inline-flex;
        align-items: center;
        justify-content: center;
    }

    .logs-search-clear:hover {
        color: #475569;
    }

    /* Modern Folder/Panel Tabs Bar */
    .logs-tabs-nav {
        display: flex;
        align-items: flex-end;
        gap: 0.4rem;
        padding: 0.6rem 1.25rem 0;
        background: #f8fafc;
        border-top: 1px solid #f1f5f9;
        border-bottom: 1px solid var(--border-color);
        overflow-x: auto;
        scrollbar-width: none;
    }

    .logs-tabs-nav::-webkit-scrollbar {
        display: none;
    }

    .logs-tab-btn {
        position: relative;
        display: inline-flex;
        align-items: center;
        gap: 0.5rem;
        padding: 0.62rem 1rem;
        border: 1px solid transparent;
        border-bottom: 0;
        border-radius: 10px 10px 0 0;
        background: transparent;
        color: #64748b;
        font-size: 0.84rem;
        font-weight: 600;
        white-space: nowrap;
        cursor: pointer;
        transition: color 0.16s ease, background-color 0.16s ease, border-color 0.16s ease;
    }

    .logs-tab-btn::before {
        content: "";
        position: absolute;
        top: -1px;
        left: -1px;
        right: -1px;
        height: 3px;
        border-radius: 10px 10px 0 0;
        background: transparent;
        transition: background-color 0.16s ease;
    }

    .logs-tab-btn:hover:not(.is-active) {
        color: #0f172a;
        background: rgba(255, 255, 255, 0.7);
        border-color: rgba(226, 232, 240, 0.7);
    }

    .logs-tab-btn:focus-visible {
        outline: 2px solid var(--primary);
        outline-offset: -2px;
    }

    .logs-tab-btn.is-active {
        background: #ffffff;
        border-color: var(--border-color);
        margin-bottom: -1px;
        padding-bottom: calc(0.62rem + 1px);
        z-index: 2;
        box-shadow: 0 -2px 8px -4px rgba(15, 23, 42, 0.08);
    }

    .logs-tab-count {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-width: 1.5rem;
        height: 1.32rem;
        padding: 0 0.45rem;
        border-radius: 999px;
        font-size: 0.72rem;
        font-weight: 700;
        background: #e2e8f0;
        color: #475569;
        transition: background-color 0.16s ease, color 0.16s ease;
    }

    /* Per-tab theme colors */
    .logs-tab-btn[data-filter="all"].is-active {
        color: #4338ca;
    }
    .logs-tab-btn[data-filter="all"].is-active::before {
        background: #4f46e5;
    }
    .logs-tab-btn[data-filter="all"].is-active .logs-tab-count {
        background: #4f46e5;
        color: #ffffff;
    }

    .logs-tab-btn[data-filter="pending"].is-active {
        color: #b45309;
    }
    .logs-tab-btn[data-filter="pending"].is-active::before {
        background: #f59e0b;
    }
    .logs-tab-btn[data-filter="pending"].is-active .logs-tab-count {
        background: #f59e0b;
        color: #1e293b;
    }
    .logs-tab-btn[data-filter="pending"]:not(.is-active) .logs-tab-count.has-items {
        background: #fef3c7;
        color: #b45309;
    }

    .logs-tab-btn[data-filter="failed"].is-active {
        color: #b91c1c;
    }
    .logs-tab-btn[data-filter="failed"].is-active::before {
        background: #ef4444;
    }
    .logs-tab-btn[data-filter="failed"].is-active .logs-tab-count {
        background: #ef4444;
        color: #ffffff;
    }
    .logs-tab-btn[data-filter="failed"]:not(.is-active) .logs-tab-count.has-items {
        background: #fee2e2;
        color: #b91c1c;
    }

    .logs-tab-btn[data-filter="success"].is-active {
        color: #15803d;
    }
    .logs-tab-btn[data-filter="success"].is-active::before {
        background: #22c55e;
    }
    .logs-tab-btn[data-filter="success"].is-active .logs-tab-count {
        background: #16a34a;
        color: #ffffff;
    }
    .logs-tab-btn[data-filter="success"]:not(.is-active) .logs-tab-count.has-items {
        background: #dcfce7;
        color: #15803d;
    }

    .logs-tab-context {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 0.5rem;
        padding: 0.6rem 1.25rem;
        background: #ffffff;
        border-bottom: 1px solid #f1f5f9;
        font-size: 0.78rem;
        color: #64748b;
    }

    .logs-empty-icon {
        width: 46px;
        height: 46px;
        border-radius: 12px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 1.25rem;
        margin-bottom: 0.6rem;
    }

    @media (max-width: 575.98px) {
        .logs-tabs-nav {
            padding: 0.5rem 0.75rem 0;
        }
        .logs-tab-btn {
            padding: 0.55rem 0.78rem;
            font-size: 0.8rem;
        }
        .logs-search-wrap {
            max-width: 100%;
        }
    }
</style>
@endpush

@section('content')
@if (! $currentEvent)
    <div class="saas-card">
        <div class="saas-card-body text-center py-5">
            <i class="bi bi-journal-text fs-1 text-secondary"></i>
            <h3 class="h5 fw-bold mt-3">No Active Event Assigned</h3>
            <p class="text-secondary small mb-0">
                No active city event is currently assigned to your account. Please ask your Administrator to assign your stall.
            </p>
        </div>
    </div>
@else
    @php
        $effectiveDriver = $printerConfig['driver'] ?? $currentEvent->printer_mode;
        $configuredDriver = $printerConfig['configured_driver'] ?? $effectiveDriver;
        $effectiveAutoPrint = (bool) ($printerConfig['auto_print'] ?? $currentEvent->printer_auto_print);
        $isSpotPull = (bool) ($usesSpotPull ?? false);
        $isBrowserAutoPrint = (bool) ($usesBrowserAutoPrint ?? false);
        $isWindowsFallback = ! ($directWindowsSupported ?? false) && in_array($configuredDriver, ['auto', 'windows_usb'], true);
        $agentOnline = (bool) ($printerDiagnostics['agent_online'] ?? false);
        $paperMm = (int) ($printerConfig['paper_width'] ?? $currentEvent->printer_paper_width ?: 80);
        $displayPrinterName = ($printerConfig['printer_name'] ?? '') !== ''
            ? $printerConfig['printer_name']
            : 'POS-80C';
        $diagLevel = $printerDiagnostics['level'] ?? 'ok';
        $diagReason = $printerDiagnostics['reason'] ?? '';
        $diagAlertClass = $diagLevel === 'danger' ? 'alert-danger' : ($diagLevel === 'warning' ? 'alert-warning' : 'alert-success');
        $liveServerUrl = rtrim(request()->getSchemeAndHttpHost() . request()->getBaseUrl(), '/');
        $agentPrinterArg = trim((string) ($printerConfig['printer_name'] ?? $currentEvent->printer_name ?? 'POS-80C'));
        $agentLaunchCmd = 'scripts\\launch-stall-print-agent.bat "' . $liveServerUrl . '" "' . $currentEvent->code . '" "' . ($stallPrintAgentKey ?? '') . '"'
            . ($agentPrinterArg !== '' ? ' "' . $agentPrinterArg . '"' : '');
        $agentSilentCmd = 'wscript.exe scripts\\start-stall-print-agent-silent.vbs "' . $liveServerUrl . '" "' . $currentEvent->code . '" "' . ($stallPrintAgentKey ?? '') . '"'
            . ($agentPrinterArg !== '' ? ' "' . $agentPrinterArg . '"' : '');
        $connectorDownloadUrl = route('admin.stall.print-agent.download', ['event_id' => $currentEvent->id]);
    @endphp

    <!-- Stall Header & Printer Status Strip -->
    <div class="saas-card mb-2">
        <div class="saas-card-body py-2 px-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <span class="badge-soft badge-soft-primary">{{ $currentEvent->code }}</span>
                <strong class="small text-dark">{{ $currentEvent->name }}</strong>
                <span class="text-secondary small">&bull; {{ $displayPrinterName }} ({{ $paperMm }}mm)</span>
                @if ($isWindowsFallback && $agentOnline)
                    <span class="badge-soft badge-soft-success" id="logsAgentHealthBadge">
                        Silent Print Connector Online
                    </span>
                @elseif ($isBrowserAutoPrint)
                    <span class="badge-soft badge-soft-info" id="logsAgentHealthBadge">
                        Browser Print Fallback
                    </span>
                @elseif ($isWindowsFallback)
                    <span class="badge-soft badge-soft-warning" id="logsAgentHealthBadge">
                        Print Connector Offline
                    </span>
                @else
                    <span class="badge-soft badge-soft-success" id="logsAgentHealthBadge">
                        {{ $effectiveAutoPrint ? 'Direct Auto-Print Active' : 'Manual Print' }}
                    </span>
                @endif
            </div>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <form method="POST" action="{{ route('admin.stall.print-test', ['event_id' => $currentEvent->id]) }}" class="d-inline">
                    @csrf
                    <button type="submit" class="btn btn-sm btn-outline-success">
                        <i class="bi bi-printer me-1"></i> Test Print
                    </button>
                </form>
                <button type="button" class="btn btn-sm btn-outline-primary" id="refreshLogsBtn">
                    <i class="bi bi-arrow-clockwise me-1"></i> Refresh Now
                </button>
                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#logsPrintSetupModal">
                    <i class="bi bi-gear me-1"></i> Printer Setup
                </button>
            </div>
        </div>

        <div class="px-3 pb-2" id="logsReasonWrap">
            <div class="alert {{ $diagAlertClass }} py-2 px-3 mb-0 small d-flex align-items-center justify-content-between flex-wrap gap-2" id="logsReasonBanner">
                <div>
                    <i class="bi bi-info-circle-fill me-1"></i>
                    <strong>Status:</strong>
                    <span id="logsReasonText">{{ $diagReason !== '' ? $diagReason : 'Checking stall printer status...' }}</span>
                </div>
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <button type="button" class="btn btn-xs btn-outline-dark py-1 px-2" style="font-size: 0.74rem;" data-bs-toggle="modal" data-bs-target="#logsPrintSetupModal">
                        Setup Guide
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Print Status KPI Row -->
    <div class="row g-2 mb-2">
        <div class="col-6 col-xl-3">
            <div class="kpi-card logs-kpi-clickable" role="button" tabindex="0" data-kpi-tab="pending" title="View Pending tab">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="kpi-label">Pending Prints</div>
                        <div class="kpi-value mt-1 text-warning" id="logsKpiPending">{{ (int) ($printerDiagnostics['pending_count'] ?? 0) }}</div>
                    </div>
                    <div class="kpi-icon bg-warning-subtle text-warning"><i class="bi bi-hourglass-split"></i></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="kpi-card logs-kpi-clickable" role="button" tabindex="0" data-kpi-tab="failed" title="View Failed tab">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="kpi-label">Failed Prints</div>
                        <div class="kpi-value mt-1 text-danger" id="logsKpiFailed">{{ (int) ($printerDiagnostics['failed_count'] ?? 0) }}</div>
                    </div>
                    <div class="kpi-icon bg-danger-subtle text-danger"><i class="bi bi-exclamation-triangle"></i></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="kpi-card logs-kpi-clickable" role="button" tabindex="0" data-kpi-tab="success" title="View Printed tab">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="kpi-label">Printed (24h)</div>
                        <div class="kpi-value mt-1 text-success" id="logsKpiPrinted">0</div>
                    </div>
                    <div class="kpi-icon bg-success-subtle text-success"><i class="bi bi-check2-circle"></i></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="kpi-card">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="kpi-label">Print Engine</div>
                        <div class="kpi-value mt-1 fs-6" id="logsKpiAgent">
                            @if ($isWindowsFallback && $agentOnline)
                                Silent Connector Online
                            @elseif ($isBrowserAutoPrint)
                                Browser Fallback
                            @elseif ($isWindowsFallback)
                                Connector Offline
                            @else
                                Direct Windows
                            @endif
                        </div>
                        <div class="text-secondary" style="font-size: 0.7rem;" id="logsKpiAgentSub">
                            @if ($isWindowsFallback && $agentOnline)
                                {{ $printerDiagnostics['agent_last_seen'] ?? 'Connected' }} &bull; {{ $displayPrinterName }}
                            @elseif ($isBrowserAutoPrint)
                                Browser Print Dialog &bull; {{ $displayPrinterName }}
                            @elseif ($isWindowsFallback)
                                Install connector on stall PC
                            @else
                                {{ $displayPrinterName }}
                            @endif
                        </div>
                    </div>
                    <div class="kpi-icon bg-info-subtle text-info"><i class="bi bi-usb-symbol"></i></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Print Pending & Log Table -->
    <div class="saas-card overflow-hidden">
        <div class="saas-card-header border-bottom-0 flex-wrap gap-2">
            <div>
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <h3 class="h6 fw-bold mb-0"><i class="bi bi-journal-text me-1 text-primary"></i> Print Pending &amp; Log</h3>
                    <span class="logs-live-pill"><span class="logs-live-dot"></span>Live</span>
                </div>
                <div class="text-secondary mt-1" style="font-size: 0.76rem;">Live queue, print history, and reason why any token has not printed yet.</div>
            </div>
            <div class="logs-search-wrap">
                <i class="bi bi-search logs-search-icon"></i>
                <input type="text" class="form-control form-control-sm logs-search-input" id="logsSearchInput" placeholder="Search token, order, customer..." aria-label="Search print logs">
                <button type="button" class="logs-search-clear" id="logsSearchClear" aria-label="Clear search">
                    <i class="bi bi-x-circle-fill"></i>
                </button>
            </div>
        </div>

        <div class="logs-tabs-nav" role="tablist" aria-label="Print log status tabs">
            <button type="button" role="tab" id="logsTabAll" aria-selected="true" aria-controls="logsTabPanel" class="logs-tab-btn is-active js-logs-filter" data-filter="all">
                <i class="bi bi-layers-fill"></i>
                <span>All</span>
                <span class="logs-tab-count" id="logsTabAllCount">0</span>
            </button>
            <button type="button" role="tab" id="logsTabPending" aria-selected="false" aria-controls="logsTabPanel" class="logs-tab-btn js-logs-filter" data-filter="pending">
                <i class="bi bi-hourglass-split"></i>
                <span>Pending</span>
                <span class="logs-tab-count" id="logsTabPendingCount">0</span>
            </button>
            <button type="button" role="tab" id="logsTabFailed" aria-selected="false" aria-controls="logsTabPanel" class="logs-tab-btn js-logs-filter" data-filter="failed">
                <i class="bi bi-exclamation-triangle-fill"></i>
                <span>Failed</span>
                <span class="logs-tab-count" id="logsTabFailedCount">0</span>
            </button>
            <button type="button" role="tab" id="logsTabSuccess" aria-selected="false" aria-controls="logsTabPanel" class="logs-tab-btn js-logs-filter" data-filter="success">
                <i class="bi bi-check-circle-fill"></i>
                <span>Printed</span>
                <span class="logs-tab-count" id="logsTabSuccessCount">0</span>
            </button>
        </div>

        <div id="logsTabPanel" role="tabpanel" aria-labelledby="logsTabAll">
            <div class="logs-tab-context">
                <div class="d-flex align-items-center gap-2" id="logsTabContextDesc">
                    <i class="bi bi-layers-fill text-primary"></i>
                    <span>Showing all live queue and recent print history jobs.</span>
                </div>
                <div class="fw-medium text-secondary" id="logsTabShowingCount">Loading...</div>
            </div>
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th>Token / Order</th>
                            <th>Status</th>
                            <th>Printer &amp; Tries</th>
                            <th>Reason for Not Printing / Print Log</th>
                            <th>Time</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody id="stallLogsTableBody">
                        <tr><td colspan="6" class="text-center text-secondary py-4">Loading stall print logs...</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Printer Setup Modal -->
    <div class="modal fade" id="logsPrintSetupModal" tabindex="-1" aria-labelledby="logsPrintSetupModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content border-0 shadow">
                <div class="modal-header border-bottom">
                    <h5 class="modal-title h6 fw-bold" id="logsPrintSetupModalLabel">
                        <i class="bi bi-printer me-1 text-primary"></i> Direct POS-80C Print Setup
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
                                Paid orders print automatically to <strong>{{ $displayPrinterName }}</strong> in ~1 second without any Windows print popup and even when Chrome is closed.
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
                                    <a href="{{ $connectorDownloadUrl }}" class="btn btn-sm btn-primary">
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
                                <li>Extract the ZIP and double-click <code>Install-and-Start-Printer.bat</code> <strong>once</strong>.</li>
                                <li>It runs silently in the background, auto-starts with Windows, and prints every paid token automatically with zero popups.</li>
                            </ol>
                            <div class="text-secondary mt-2" style="font-size: 0.72rem;">
                                Server URL: <code>{{ $liveServerUrl }}</code> &bull; Event Code: <code>{{ $currentEvent->code }}</code> &bull; Agent Key: <code>{{ $stallPrintAgentKey }}</code>
                            </div>
                        </div>

                        <details class="mb-0">
                            <summary class="text-secondary fw-medium" style="cursor: pointer; font-size: 0.76rem;">
                                Manual / Developer Run Commands (from project <code>scripts/</code> folder)
                            </summary>
                            <div class="mt-2">
                                <div class="bg-dark text-light rounded p-2 font-monospace" style="font-size: 0.72rem; word-break: break-all;">{{ $agentLaunchCmd }}</div>
                                <div class="text-secondary mt-2" style="font-size: 0.72rem;">Hidden background mode:</div>
                                <div class="bg-dark text-light rounded p-2 mt-1 font-monospace" style="font-size: 0.72rem; word-break: break-all;">{{ $agentSilentCmd }}</div>
                            </div>
                        </details>
                    @elseif ($isBrowserAutoPrint)
                        <div class="alert alert-warning border-0 mb-0">
                            <div class="fw-bold mb-1">Browser Print Dialog Fallback is Active</div>
                            <div class="small">
                                This event is currently set to <strong>Browser Print Dialog (Manual Fallback)</strong>, which opens Chrome's print dialog. Change the event's Print Mode to <strong>Smart Auto-Print</strong> and install the Silent Print Connector for automatic zero-popup printing.
                            </div>
                        </div>
                    @else
                        <p class="mb-0 text-secondary">
                            SpotPOS is running locally on Windows and sends raw ESC/POS directly to <strong>{{ $displayPrinterName }}</strong> without needing a remote print connector.
                        </p>
                    @endif
                </div>
                <div class="modal-footer border-top">
                    <button type="button" class="btn btn-sm btn-primary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>
@endif
@endsection

@push('scripts')
@if ($currentEvent)
@php
    $logsFeedUrl = route('admin.stall.feed', ['event_id' => $currentEvent->id]);
@endphp
<script>
document.addEventListener('DOMContentLoaded', function () {
    const feedUrl = @json($logsFeedUrl);
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const tableBody = document.getElementById('stallLogsTableBody');
    const agentBadge = document.getElementById('logsAgentHealthBadge');
    const reasonBanner = document.getElementById('logsReasonBanner');
    const reasonText = document.getElementById('logsReasonText');
    const tabPanel = document.getElementById('logsTabPanel');
    const contextDescEl = document.getElementById('logsTabContextDesc');
    const showingCountEl = document.getElementById('logsTabShowingCount');
    const searchInput = document.getElementById('logsSearchInput');
    const searchClear = document.getElementById('logsSearchClear');
    const tabButtons = Array.from(document.querySelectorAll('.js-logs-filter'));
    const kpiCards = Array.from(document.querySelectorAll('.logs-kpi-clickable'));

    const TAB_META = {
        all: {
            tabId: 'logsTabAll',
            hash: '#all',
            icon: 'bi-layers-fill text-primary',
            desc: 'Showing all live queue and recent print history jobs.',
            emptyIcon: 'bi-journal-text',
            emptyIconClass: 'bg-primary-subtle text-primary',
            emptyTitle: 'No print jobs logged yet',
            emptySub: 'Paid orders and test prints for this stall will appear here automatically.',
        },
        pending: {
            tabId: 'logsTabPending',
            hash: '#pending',
            icon: 'bi-hourglass-split text-warning',
            desc: 'Jobs queued in the print pipeline or waiting for printer confirmation.',
            emptyIcon: 'bi-check2-circle',
            emptyIconClass: 'bg-success-subtle text-success',
            emptyTitle: 'No pending print jobs',
            emptySub: 'Everything in the queue has been processed.',
        },
        failed: {
            tabId: 'logsTabFailed',
            hash: '#failed',
            icon: 'bi-exclamation-triangle-fill text-danger',
            desc: 'Jobs that failed to print. Check the reason below and click Retry to re-queue.',
            emptyIcon: 'bi-shield-check',
            emptyIconClass: 'bg-success-subtle text-success',
            emptyTitle: 'No failed print jobs',
            emptySub: 'All recent print dispatches completed without errors.',
        },
        success: {
            tabId: 'logsTabSuccess',
            hash: '#printed',
            icon: 'bi-check-circle-fill text-success',
            desc: 'Successfully printed tokens and receipts.',
            emptyIcon: 'bi-printer',
            emptyIconClass: 'bg-secondary-subtle text-secondary',
            emptyTitle: 'No printed jobs yet',
            emptySub: 'Completed print receipts will show up here once printed.',
        },
    };

    function resolveInitialFilter() {
        const params = new URLSearchParams(window.location.search);
        const raw = (params.get('tab') || window.location.hash.replace('#', '') || 'all').toLowerCase();
        if (raw === 'printed' || raw === 'success') return 'success';
        if (raw === 'pending' || raw === 'failed' || raw === 'all') return raw;
        return 'all';
    }

    let activeFilter = resolveInitialFilter();
    let searchQuery = '';
    let cachedJobs = [];
    let cachedCounts = {};
    let cachedDiagnostics = null;

    function esc(str) {
        return String(str ?? '').replace(/[&<>"']/g, function (m) {
            return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m];
        });
    }

    function fmtInt(n) {
        return Number(n || 0).toLocaleString();
    }

    function jobBadgeClass(status) {
        if (status === 'success') return 'badge-soft-success';
        if (status === 'failed') return 'badge-soft-danger';
        if (status === 'pending' || status === 'printing') return 'badge-soft-warning';
        return 'badge-soft-secondary';
    }

    function jobStatusIcon(status) {
        if (status === 'success') return 'bi-check-circle-fill';
        if (status === 'failed') return 'bi-exclamation-triangle-fill';
        if (status === 'printing') return 'bi-arrow-repeat';
        if (status === 'pending') return 'bi-hourglass-split';
        return 'bi-circle';
    }

    function jobStatusLabel(status) {
        if (status === 'success') return 'Printed';
        if (status === 'failed') return 'Failed';
        if (status === 'printing') return 'Printing';
        if (status === 'pending') return 'Pending';
        return status || 'Unknown';
    }

    function renderDiagnostics(diagnostics, counts, jobsList) {
        cachedDiagnostics = diagnostics || null;
        const list = Array.isArray(jobsList) ? jobsList : cachedJobs;
        const pendingInList = list.filter((j) => j.status === 'pending' || j.status === 'printing').length;
        const failedInList = list.filter((j) => j.status === 'failed').length;
        const successInList = list.filter((j) => j.status === 'success').length;

        const pendingCount = Math.max(
            Number(counts?.pending_prints ?? 0),
            Number(diagnostics?.pending_count ?? 0),
            pendingInList
        );
        const failedCount = Math.max(
            Number(counts?.failed_prints ?? 0),
            Number(diagnostics?.failed_count ?? 0),
            failedInList
        );
        const printedCount = Number(counts?.printed_jobs ?? successInList);

        document.getElementById('logsKpiPending').textContent = fmtInt(pendingCount);
        document.getElementById('logsKpiFailed').textContent = fmtInt(failedCount);
        document.getElementById('logsKpiPrinted').textContent = fmtInt(printedCount);

        const kpiAgentEl = document.getElementById('logsKpiAgent');
        const kpiAgentSubEl = document.getElementById('logsKpiAgentSub');

        if (diagnostics) {
            if (diagnostics.agent_online) {
                if (agentBadge) {
                    agentBadge.className = 'badge-soft badge-soft-success';
                    agentBadge.textContent = 'Silent Print Connector Online' + (diagnostics.agent_last_seen_time ? ' (' + diagnostics.agent_last_seen_time + ')' : '');
                }
                if (kpiAgentEl) {
                    kpiAgentEl.textContent = 'Silent Connector Online';
                    kpiAgentEl.className = 'kpi-value mt-1 fs-6 text-success';
                }
                if (kpiAgentSubEl) {
                    kpiAgentSubEl.textContent = (diagnostics.agent_last_seen ? ('Last seen ' + diagnostics.agent_last_seen) : 'Connected') + ' • ' + (diagnostics.printer_name || 'POS-80C');
                }
            } else if (diagnostics.browser_auto_print) {
                if (agentBadge) {
                    agentBadge.className = 'badge-soft badge-soft-info';
                    agentBadge.textContent = 'Browser Print Fallback';
                }
                if (kpiAgentEl) {
                    kpiAgentEl.textContent = 'Browser Fallback';
                    kpiAgentEl.className = 'kpi-value mt-1 fs-6 text-info';
                }
                if (kpiAgentSubEl) {
                    kpiAgentSubEl.textContent = 'Browser Print Dialog • ' + (diagnostics.printer_name || 'POS-80C');
                }
            } else if (diagnostics.uses_windows_agent) {
                if (agentBadge) {
                    agentBadge.className = 'badge-soft badge-soft-warning';
                    agentBadge.textContent = 'Print Connector Offline';
                }
                if (kpiAgentEl) {
                    kpiAgentEl.textContent = 'Connector Offline';
                    kpiAgentEl.className = 'kpi-value mt-1 fs-6 text-warning';
                }
                if (kpiAgentSubEl) {
                    kpiAgentSubEl.textContent = diagnostics.agent_last_seen
                        ? ('Last seen ' + diagnostics.agent_last_seen)
                        : 'Run Install-and-Start-Printer.bat once';
                }
            }
        }

        if (reasonBanner && reasonText && diagnostics) {
            const level = diagnostics.level || 'ok';
            reasonBanner.className = 'alert py-2 px-3 mb-0 small d-flex align-items-center justify-content-between flex-wrap gap-2 ' + (
                level === 'danger' ? 'alert-danger' : (level === 'warning' ? 'alert-warning' : 'alert-success')
            );
            reasonText.textContent = diagnostics.reason || 'Printer status normal.';
        }
    }

    function updateTabUI(updateHash) {
        const meta = TAB_META[activeFilter] || TAB_META.all;

        tabButtons.forEach(function (btn) {
            const isActive = (btn.getAttribute('data-filter') || 'all') === activeFilter;
            btn.classList.toggle('is-active', isActive);
            btn.setAttribute('aria-selected', isActive ? 'true' : 'false');
        });

        kpiCards.forEach(function (card) {
            const isActive = card.getAttribute('data-kpi-tab') === activeFilter;
            card.classList.toggle('is-kpi-active', isActive);
        });

        if (tabPanel) {
            tabPanel.setAttribute('aria-labelledby', meta.tabId);
        }

        if (contextDescEl) {
            contextDescEl.innerHTML = '<i class="bi ' + esc(meta.icon) + '"></i><span>' + esc(meta.desc) + '</span>';
        }

        if (updateHash && window.history?.replaceState) {
            window.history.replaceState(null, '', meta.hash);
        }
    }

    function setTabCount(elId, count) {
        const el = document.getElementById(elId);
        if (!el) return;
        el.textContent = fmtInt(count);
        el.classList.toggle('has-items', count > 0);
    }

    function renderJobs(jobs, counts) {
        const list = Array.isArray(jobs) ? jobs : [];
        cachedJobs = list;
        cachedCounts = counts || {};

        const pendingInList = list.filter((j) => j.status === 'pending' || j.status === 'printing').length;
        const failedInList = list.filter((j) => j.status === 'failed').length;
        const successInList = list.filter((j) => j.status === 'success').length;

        setTabCount('logsTabAllCount', list.length);
        setTabCount('logsTabPendingCount', pendingInList);
        setTabCount('logsTabFailedCount', failedInList);
        setTabCount('logsTabSuccessCount', successInList);

        const tabFiltered = list.filter(function (job) {
            if (activeFilter === 'pending') return job.status === 'pending' || job.status === 'printing';
            if (activeFilter === 'failed') return job.status === 'failed';
            if (activeFilter === 'success') return job.status === 'success';
            return true;
        });

        const term = searchQuery.trim().toLowerCase();
        const filtered = term
            ? tabFiltered.filter(function (job) {
                const haystack = [
                    job.token_number,
                    job.order_number,
                    job.customer_name,
                    job.printer_name,
                    job.reason,
                    job.error_message,
                    jobStatusLabel(job.status),
                ].filter(Boolean).join(' ').toLowerCase();
                return haystack.includes(term);
            })
            : tabFiltered;

        if (showingCountEl) {
            if (term) {
                showingCountEl.textContent = 'Showing ' + fmtInt(filtered.length) + ' of ' + fmtInt(tabFiltered.length) + ' matching';
            } else {
                showingCountEl.textContent = fmtInt(filtered.length) + (filtered.length === 1 ? ' job' : ' jobs');
            }
        }

        if (!filtered.length) {
            const meta = TAB_META[activeFilter] || TAB_META.all;
            if (term) {
                tableBody.innerHTML = `
                    <tr>
                        <td colspan="6" class="text-center py-5">
                            <div class="logs-empty-icon bg-secondary-subtle text-secondary mx-auto">
                                <i class="bi bi-search"></i>
                            </div>
                            <div class="fw-semibold text-dark small">No matching print jobs</div>
                            <div class="text-secondary mt-1" style="font-size: 0.78rem;">No results in this tab for &ldquo;${esc(searchQuery.trim())}&rdquo;.</div>
                            <button type="button" class="btn btn-sm btn-outline-secondary mt-3 js-clear-logs-search">Clear Search</button>
                        </td>
                    </tr>
                `;
            } else {
                tableBody.innerHTML = `
                    <tr>
                        <td colspan="6" class="text-center py-5">
                            <div class="logs-empty-icon ${esc(meta.emptyIconClass)} mx-auto">
                                <i class="bi ${esc(meta.emptyIcon)}"></i>
                            </div>
                            <div class="fw-semibold text-dark small">${esc(meta.emptyTitle)}</div>
                            <div class="text-secondary mt-1" style="font-size: 0.78rem;">${esc(meta.emptySub)}</div>
                        </td>
                    </tr>
                `;
            }
            return;
        }

        tableBody.innerHTML = filtered.map(function (job) {
            const tokenLabel = job.token_number || job.order_number || ('#' + job.id);
            const timeText = job.printed_at || job.updated_at || job.created_at || '';
            const reasonTextVal = job.reason || job.error_message || '';
            const reasonClass = job.status === 'failed'
                ? 'text-danger fw-medium'
                : (job.status === 'pending' || job.status === 'printing' ? 'text-warning-emphasis' : 'text-secondary');
            const isReprint = job.job_type === 'reprint_token' || job.job_type === 'reprint_order';

            const actions = [];
            if (job.status === 'failed' || job.status === 'printing') {
                actions.push(`
                    <button type="button" class="btn btn-sm btn-outline-warning js-log-retry" data-retry-url="${esc(job.retry_url)}" title="Re-queue for Print">
                        <i class="bi bi-arrow-repeat me-1"></i>Retry
                    </button>
                `);
            }
            if (job.receipt_url) {
                actions.push(`
                    <a href="${esc(job.receipt_url)}" target="_blank" class="btn btn-sm btn-outline-secondary" title="Preview Ticket">
                        <i class="bi bi-ticket-perforated"></i>
                    </a>
                `);
            }

            return `
                <tr>
                    <td>
                        <div class="d-flex align-items-center gap-1 flex-wrap">
                            <span class="fw-bold small text-dark">${esc(tokenLabel)}</span>
                            ${isReprint ? '<span class="badge-soft badge-soft-info" style="font-size: 0.65rem; padding: 0.15em 0.5em;">Reprint</span>' : ''}
                        </div>
                        <div class="text-secondary" style="font-size: 0.72rem;">${esc(job.order_number || '')}${job.customer_name ? ' &bull; ' + esc(job.customer_name) : ''}</div>
                    </td>
                    <td>
                        <span class="badge-soft ${jobBadgeClass(job.status)}">
                            <i class="bi ${jobStatusIcon(job.status)}"></i>
                            ${esc(jobStatusLabel(job.status))}
                        </span>
                    </td>
                    <td class="small">
                        <div class="fw-medium">${esc(job.printer_name || 'POS-80C')}</div>
                        <div class="text-secondary" style="font-size: 0.72rem;">Attempt #${fmtInt(job.attempts || 1)}</div>
                    </td>
                    <td style="min-width: 240px; white-space: normal;">
                        <div class="${reasonClass}" style="font-size: 0.78rem; line-height: 1.4;">${esc(reasonTextVal || '—')}</div>
                    </td>
                    <td class="small text-secondary text-nowrap">${esc(timeText)}</td>
                    <td class="text-end text-nowrap">
                        <div class="d-inline-flex gap-1">${actions.join('')}</div>
                    </td>
                </tr>
            `;
        }).join('');
    }

    function setActiveFilter(filter, updateHash = true) {
        activeFilter = TAB_META[filter] ? filter : 'all';
        updateTabUI(updateHash);
        renderJobs(cachedJobs, cachedCounts);
    }

    async function loadLogs() {
        try {
            const res = await fetch(feedUrl, { headers: { 'Accept': 'application/json' } });
            if (!res.ok) return;
            const data = await res.json();
            renderDiagnostics(data.printer_diagnostics, data.counts, data.printer_jobs);
            renderJobs(data.printer_jobs, data.counts);
        } catch (e) {
            // Silent retry on next poll
        }
    }

    tabButtons.forEach(function (btn, index) {
        btn.addEventListener('click', function () {
            setActiveFilter(btn.getAttribute('data-filter') || 'all', true);
        });

        btn.addEventListener('keydown', function (e) {
            let nextIndex = null;
            if (e.key === 'ArrowRight') nextIndex = (index + 1) % tabButtons.length;
            else if (e.key === 'ArrowLeft') nextIndex = (index - 1 + tabButtons.length) % tabButtons.length;
            else if (e.key === 'Home') nextIndex = 0;
            else if (e.key === 'End') nextIndex = tabButtons.length - 1;

            if (nextIndex !== null) {
                e.preventDefault();
                const target = tabButtons[nextIndex];
                target.focus();
                setActiveFilter(target.getAttribute('data-filter') || 'all', true);
            }
        });
    });

    kpiCards.forEach(function (card) {
        const targetTab = card.getAttribute('data-kpi-tab');
        if (!targetTab) return;
        card.addEventListener('click', function () {
            setActiveFilter(targetTab, true);
        });
        card.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                setActiveFilter(targetTab, true);
            }
        });
    });

    if (searchInput) {
        searchInput.addEventListener('input', function () {
            searchQuery = searchInput.value || '';
            if (searchClear) {
                searchClear.classList.toggle('visible', searchQuery.trim().length > 0);
            }
            renderJobs(cachedJobs, cachedCounts);
        });
    }

    searchClear?.addEventListener('click', function () {
        if (!searchInput) return;
        searchInput.value = '';
        searchQuery = '';
        searchClear.classList.remove('visible');
        renderJobs(cachedJobs, cachedCounts);
        searchInput.focus();
    });

    document.addEventListener('click', function (e) {
        if (e.target.closest('.js-clear-logs-search')) {
            if (searchInput) searchInput.value = '';
            searchQuery = '';
            searchClear?.classList.remove('visible');
            renderJobs(cachedJobs, cachedCounts);
        }
    });

    window.addEventListener('spotpos:print-job-updated', function () {
        loadLogs();
    });

    document.getElementById('refreshLogsBtn')?.addEventListener('click', function () {
        loadLogs();
        window.SpotPosAutoPrinter?.pollNow();
    });

    document.addEventListener('click', async function (e) {
        const retryBtn = e.target.closest('.js-log-retry');
        if (!retryBtn) return;
        const retryUrl = retryBtn.getAttribute('data-retry-url');
        if (!retryUrl) return;
        retryBtn.disabled = true;
        try {
            await fetch(retryUrl, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
            });
            await loadLogs();
            window.SpotPosAutoPrinter?.pollNow();
        } finally {
            retryBtn.disabled = false;
        }
    });

    updateTabUI(false);
    loadLogs();
    setInterval(loadLogs, 4000);
});
</script>
@endif
@endpush
