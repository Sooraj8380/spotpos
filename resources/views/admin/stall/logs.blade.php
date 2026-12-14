@extends('admin.layouts.app')

@section('title', 'Stall Print Logs')
@section('page-title', $currentEvent ? ($currentEvent->name . ' — Print Pending & Logs') : 'Stall Print Logs')
@section('page-subtitle', $currentEvent ? ($currentEvent->place . ' • ' . $currentEvent->code . ' • Pending prints, history, and reason if not printing') : 'Assigned stall print status and diagnostics')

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
            <div class="kpi-card">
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
            <div class="kpi-card">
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
            <div class="kpi-card">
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
    <div class="saas-card">
        <div class="saas-card-header flex-wrap gap-2">
            <div>
                <h3 class="h6 fw-bold mb-0"><i class="bi bi-journal-text me-1 text-primary"></i> Print Pending &amp; Log</h3>
                <div class="text-secondary" style="font-size: 0.76rem;">Live queue, print history, and reason why any token has not printed yet.</div>
            </div>
            <div class="btn-group btn-group-sm" role="group" aria-label="Print log filter">
                <button type="button" class="btn btn-primary active js-logs-filter" data-filter="all">
                    All <span class="badge bg-white text-primary ms-1" id="logsTabAllCount">0</span>
                </button>
                <button type="button" class="btn btn-outline-secondary js-logs-filter" data-filter="pending">
                    Pending <span class="badge bg-warning text-dark ms-1" id="logsTabPendingCount">0</span>
                </button>
                <button type="button" class="btn btn-outline-secondary js-logs-filter" data-filter="failed">
                    Failed <span class="badge bg-danger text-white ms-1" id="logsTabFailedCount">0</span>
                </button>
                <button type="button" class="btn btn-outline-secondary js-logs-filter" data-filter="success">
                    Printed <span class="badge bg-success text-white ms-1" id="logsTabSuccessCount">0</span>
                </button>
            </div>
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

    let activeFilter = 'all';
    let cachedJobs = [];
    let cachedCounts = {};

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

    function jobStatusLabel(status) {
        if (status === 'success') return 'Printed';
        if (status === 'failed') return 'Failed';
        if (status === 'printing') return 'Printing';
        if (status === 'pending') return 'Pending';
        return status || 'Unknown';
    }

    function renderDiagnostics(diagnostics, counts) {
        const pendingCount = Number(counts?.pending_prints ?? diagnostics?.pending_count ?? 0);
        const failedCount = Number(counts?.failed_prints ?? diagnostics?.failed_count ?? 0);
        const printedCount = Number(counts?.printed_jobs ?? 0);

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

    function renderJobs(jobs, counts) {
        const list = Array.isArray(jobs) ? jobs : [];
        cachedJobs = list;
        cachedCounts = counts || {};

        const pendingInList = list.filter((j) => j.status === 'pending' || j.status === 'printing').length;
        const failedInList = list.filter((j) => j.status === 'failed').length;
        const successInList = list.filter((j) => j.status === 'success').length;

        document.getElementById('logsTabAllCount').textContent = fmtInt(list.length);
        document.getElementById('logsTabPendingCount').textContent = fmtInt(Number(counts?.pending_prints ?? pendingInList));
        document.getElementById('logsTabFailedCount').textContent = fmtInt(Number(counts?.failed_prints ?? failedInList));
        document.getElementById('logsTabSuccessCount').textContent = fmtInt(Number(counts?.printed_jobs ?? successInList));

        const filtered = list.filter(function (job) {
            if (activeFilter === 'pending') return job.status === 'pending' || job.status === 'printing';
            if (activeFilter === 'failed') return job.status === 'failed';
            if (activeFilter === 'success') return job.status === 'success';
            return true;
        });

        if (!filtered.length) {
            const emptyMsg = activeFilter === 'all'
                ? 'No print jobs logged yet for this stall.'
                : ('No ' + activeFilter + ' print jobs found.');
            tableBody.innerHTML = '<tr><td colspan="6" class="text-center text-secondary py-4">' + esc(emptyMsg) + '</td></tr>';
            return;
        }

        tableBody.innerHTML = filtered.map(function (job) {
            const tokenLabel = job.token_number || job.order_number || ('#' + job.id);
            const timeText = job.printed_at || job.updated_at || job.created_at || '';
            const reasonTextVal = job.reason || job.error_message || '';
            const reasonClass = job.status === 'failed'
                ? 'text-danger fw-medium'
                : (job.status === 'pending' || job.status === 'printing' ? 'text-warning-emphasis' : 'text-secondary');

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
                        <div class="fw-semibold small">${esc(tokenLabel)}</div>
                        <div class="text-secondary" style="font-size: 0.72rem;">${esc(job.order_number || '')}${job.customer_name ? ' &bull; ' + esc(job.customer_name) : ''}</div>
                    </td>
                    <td><span class="badge-soft ${jobBadgeClass(job.status)}">${esc(jobStatusLabel(job.status))}</span></td>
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

    async function loadLogs() {
        try {
            const res = await fetch(feedUrl, { headers: { 'Accept': 'application/json' } });
            if (!res.ok) return;
            const data = await res.json();
            renderDiagnostics(data.printer_diagnostics, data.counts);
            renderJobs(data.printer_jobs, data.counts);
        } catch (e) {
            // Silent retry on next poll
        }
    }

    document.querySelectorAll('.js-logs-filter').forEach(function (btn) {
        btn.addEventListener('click', function () {
            activeFilter = btn.getAttribute('data-filter') || 'all';
            document.querySelectorAll('.js-logs-filter').forEach(function (other) {
                const isActive = other === btn;
                other.classList.toggle('btn-primary', isActive);
                other.classList.toggle('active', isActive);
                other.classList.toggle('btn-outline-secondary', !isActive);
            });
            renderJobs(cachedJobs, cachedCounts);
        });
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

    loadLogs();
    setInterval(loadLogs, 4000);
});
</script>
@endif
@endpush
