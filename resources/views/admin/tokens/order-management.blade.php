@extends('admin.layouts.app')

@section('title', 'Token Order Management')
@section('page-title', 'Token Order Management')
@section('page-subtitle', 'Stall-wise token cards with product list and delivery status')

@section('content')
<div class="token-board-toolbar saas-card">
    <div class="saas-card-header flex-column align-items-stretch gap-3">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
            <div class="token-status-tabs" role="tablist" aria-label="Token delivery status filter">
                <button
                    type="button"
                    class="token-tab-btn token-tab-pending {{ $statusFilter === 'pending' ? 'active' : '' }}"
                    data-status-tab="pending"
                >
                    <i class="bi bi-clock-history"></i>
                    <span>Pending (<span id="countPending">{{ $counts['pending'] }}</span>)</span>
                </button>
                <button
                    type="button"
                    class="token-tab-btn token-tab-hold {{ $statusFilter === 'hold' ? 'active' : '' }}"
                    data-status-tab="hold"
                >
                    <i class="bi bi-pause-circle"></i>
                    <span>Hold (<span id="countHold">{{ $counts['hold'] }}</span>)</span>
                </button>
                <button
                    type="button"
                    class="token-tab-btn token-tab-cancelled {{ $statusFilter === 'cancelled' ? 'active' : '' }}"
                    data-status-tab="cancelled"
                >
                    <i class="bi bi-x-circle"></i>
                    <span>Cancelled (<span id="countCancelled">{{ $counts['cancelled'] }}</span>)</span>
                </button>
                <button
                    type="button"
                    class="token-tab-btn token-tab-delivered {{ $statusFilter === 'delivered' ? 'active' : '' }}"
                    data-status-tab="delivered"
                >
                    <i class="bi bi-check2-circle"></i>
                    <span>Delivered (<span id="countDelivered">{{ $counts['delivered'] }}</span>)</span>
                </button>
                <button
                    type="button"
                    class="token-tab-btn token-tab-all {{ $statusFilter === 'all' ? 'active' : '' }}"
                    data-status-tab="all"
                >
                    <i class="bi bi-grid-3x3-gap-fill"></i>
                    <span>All Orders (<span id="countAll">{{ $counts['all'] }}</span>)</span>
                </button>
            </div>

            <div class="d-flex flex-wrap align-items-center gap-2">
                <span class="token-refresh-pill" id="autoRefreshCountdownPill">
                    <i class="bi bi-arrow-repeat"></i>
                    <span id="autoRefreshCountdownText">Auto Refreshing in 30s</span>
                </span>
                <button type="button" class="btn btn-sm btn-outline-primary" id="refreshBoardBtn">
                    <i class="bi bi-arrow-clockwise me-1"></i> Refresh Now
                </button>
                <a href="{{ route('admin.tokens.index') }}" class="btn btn-sm btn-outline-secondary">
                    <i class="bi bi-table me-1"></i> Table View
                </a>
            </div>
        </div>

        <form method="GET" action="{{ route('admin.tokens.order-management') }}" id="tokenBoardFilterForm" class="row g-2 align-items-end">
            <input type="hidden" name="status" id="boardStatusInput" value="{{ $statusFilter }}">
            <div class="col-md-4">
                <label class="form-label small fw-medium mb-1">Search Token / Customer</label>
                <input
                    type="text"
                    name="search"
                    id="boardSearchInput"
                    value="{{ $search }}"
                    class="form-control form-control-sm"
                    placeholder="Token no, customer name or mobile..."
                >
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label small fw-medium mb-1">Stall / Event</label>
                <select name="event_id" id="boardEventSelect" class="form-select form-select-sm" data-searchable-select data-search-placeholder="Search events...">
                    @if (! ($isStallHandler ?? false))
                        <option value="" data-search-text="all events">All Events</option>
                        <option value="general" data-search-text="general non-event" {{ $eventId === 'general' ? 'selected' : '' }}>General / Non-Event</option>
                    @endif
                    @foreach ($events as $ev)
                        <option value="{{ $ev->id }}" data-search-text="{{ $ev->name }} {{ $ev->place ?? '' }} {{ $ev->code ?? '' }}" {{ $eventId === (string) $ev->id ? 'selected' : '' }}>
                            {{ $ev->name }} ({{ $ev->code }})
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-medium mb-1">Token Date</label>
                <input type="date" name="date" id="boardDateInput" value="{{ $date }}" class="form-control form-control-sm">
            </div>
            <div class="col-12 col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-primary flex-fill">Filter</button>
                <a href="{{ route('admin.tokens.order-management') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>

    <div class="saas-card-body">
        <div class="d-flex align-items-center justify-content-between mb-3">
            <div class="small text-secondary" id="boardShowingSummary">
                Showing <span class="fw-semibold text-dark" id="showingCount">{{ count($cards) }}</span> Orders
            </div>
            <div class="small text-secondary" id="boardLastUpdated"></div>
        </div>

        <div id="tokenBoardGrid" class="row row-cols-1 row-cols-md-2 row-cols-xl-3 row-cols-xxl-4 g-3"></div>

        <div id="tokenBoardEmpty" class="text-center py-5 {{ count($cards) > 0 ? 'd-none' : '' }}">
            <i class="bi bi-ticket-perforated fs-1 text-secondary"></i>
            <h3 class="h6 fw-bold mt-3 mb-1">No Orders Found</h3>
            <p class="text-secondary small mb-0">No tokens match the selected stall or filter criteria.</p>
        </div>
    </div>
</div>

<!-- Token Status Confirmation Modal -->
<div class="modal fade" id="tokenStatusConfirmModal" tabindex="-1" aria-labelledby="tokenStatusConfirmModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered token-confirm-modal-dialog">
        <div class="modal-content border-0 shadow token-confirm-modal-content">
            <div class="modal-header token-confirm-modal-header">
                <h5 class="modal-title token-confirm-modal-title d-flex align-items-center gap-2" id="tokenStatusConfirmModalTitle">
                    <i class="bi bi-question-circle text-primary" id="tokenStatusConfirmModalIcon"></i>
                    <span id="tokenStatusConfirmModalHeading">Confirm Status Update</span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body token-confirm-modal-body">
                <p class="mb-3 text-secondary token-confirm-modal-message" id="tokenStatusConfirmModalMessage"></p>
                <div class="rounded-3 bg-light border d-flex align-items-center justify-content-between token-confirm-modal-summary">
                    <span class="fw-bold text-dark" id="tokenStatusConfirmTokenNumber"></span>
                    <span class="text-secondary text-truncate ms-2" id="tokenStatusConfirmCustomer"></span>
                </div>
            </div>
            <div class="modal-footer token-confirm-modal-footer">
                <button type="button" class="btn btn-outline-secondary token-confirm-btn" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary token-confirm-btn" id="tokenStatusConfirmSubmitBtn">Confirm</button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
@php($boardBootstrap = [
    'cards' => $cards,
    'counts' => $counts,
    'statusFilter' => $statusFilter,
    'feedUrl' => route('admin.tokens.order-management.feed'),
])
<script id="tokenOrderBoardBootstrap" type="application/json">@json($boardBootstrap)</script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const bootstrapEl = document.getElementById('tokenOrderBoardBootstrap');
    if (!bootstrapEl) {
        return;
    }

    const initialData = JSON.parse(bootstrapEl.textContent || '{}');
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    const gridEl = document.getElementById('tokenBoardGrid');
    const emptyEl = document.getElementById('tokenBoardEmpty');
    const showingCountEl = document.getElementById('showingCount');
    const lastUpdatedEl = document.getElementById('boardLastUpdated');
    const countPendingEl = document.getElementById('countPending');
    const countHoldEl = document.getElementById('countHold');
    const countCancelledEl = document.getElementById('countCancelled');
    const countDeliveredEl = document.getElementById('countDelivered');
    const countAllEl = document.getElementById('countAll');
    const statusInputEl = document.getElementById('boardStatusInput');
    const searchInputEl = document.getElementById('boardSearchInput');
    const eventSelectEl = document.getElementById('boardEventSelect');
    const dateInputEl = document.getElementById('boardDateInput');
    const refreshBtn = document.getElementById('refreshBoardBtn');
    const countdownTextEl = document.getElementById('autoRefreshCountdownText');
    const tabButtons = Array.from(document.querySelectorAll('[data-status-tab]'));

    const confirmModalEl = document.getElementById('tokenStatusConfirmModal');
    const confirmIconEl = document.getElementById('tokenStatusConfirmModalIcon');
    const confirmHeadingEl = document.getElementById('tokenStatusConfirmModalHeading');
    const confirmMessageEl = document.getElementById('tokenStatusConfirmModalMessage');
    const confirmTokenEl = document.getElementById('tokenStatusConfirmTokenNumber');
    const confirmCustomerEl = document.getElementById('tokenStatusConfirmCustomer');
    const confirmSubmitBtn = document.getElementById('tokenStatusConfirmSubmitBtn');
    const confirmModal = confirmModalEl && typeof bootstrap !== 'undefined' && bootstrap.Modal
        ? new bootstrap.Modal(confirmModalEl)
        : null;

    const state = {
        cards: Array.isArray(initialData.cards) ? initialData.cards : [],
        counts: initialData.counts || { pending: 0, hold: 0, cancelled: 0, delivered: 0, all: 0 },
        statusFilter: initialData.statusFilter || 'pending',
        hasAllStatusesLoaded: (initialData.statusFilter || 'pending') === 'all',
        feedUrl: initialData.feedUrl || '',
        inFlightUpdates: new Set(),
        pendingConfirmAction: null,
        countdownSeconds: 30,
        isFetchingFeed: false,
    };

    const STATUS_META = {
        pending: {
            cardClass: 'is-pending',
            badgeClass: 'token-status-pending',
            label: 'PENDING',
            priority: 0,
        },
        hold: {
            cardClass: 'is-hold',
            badgeClass: 'token-status-hold',
            label: 'HOLD',
            priority: 1,
        },
        delivered: {
            cardClass: 'is-delivered',
            badgeClass: 'token-status-delivered',
            label: 'DELIVERED',
            priority: 2,
        },
        cancelled: {
            cardClass: 'is-cancelled',
            badgeClass: 'token-status-cancelled',
            label: 'CANCELLED',
            priority: 3,
        },
    };

    const CONFIRM_CONFIG = {
        delivered: {
            heading: 'Mark Order as Delivered',
            iconClass: 'bi bi-check2-circle text-success',
            message: 'Are you sure you want to mark this token order as Delivered?',
            btnText: 'Yes, Mark Delivered',
            btnClass: 'btn-success',
        },
        hold: {
            heading: 'Put Order on Hold',
            iconClass: 'bi bi-pause-circle-fill text-warning',
            message: 'Are you sure you want to move this token order to Hold?',
            btnText: 'Yes, Put on Hold',
            btnClass: 'btn-warning text-dark fw-semibold',
        },
        cancelled: {
            heading: 'Cancel Order Token',
            iconClass: 'bi bi-x-circle-fill text-danger',
            message: 'Are you sure you want to cancel this token order? Cancelled orders cannot be reopened.',
            btnText: 'Yes, Cancel Order',
            btnClass: 'btn-danger',
        },
        pending: {
            heading: 'Move Order to Pending',
            iconClass: 'bi bi-arrow-counterclockwise text-primary',
            message: 'Are you sure you want to move this token order back to Pending?',
            btnText: 'Yes, Move to Pending',
            btnClass: 'btn-primary',
        },
    };

    function escapeHtml(value) {
        return String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function notify(message, variant) {
        if (window.spotposAutoPrint && typeof window.spotposAutoPrint.showToast === 'function') {
            window.spotposAutoPrint.showToast(message, variant);
            return;
        }

        const container = document.querySelector('.toast-container');
        if (!container || typeof bootstrap === 'undefined' || !bootstrap.Toast) {
            return;
        }

        const bgClass = variant === 'danger' ? 'text-bg-danger' : 'text-bg-success';
        const toastEl = document.createElement('div');
        toastEl.className = 'toast align-items-center ' + bgClass + ' border-0 shadow';
        toastEl.setAttribute('role', 'alert');
        toastEl.innerHTML =
            '<div class="d-flex">' +
            '<div class="toast-body small fw-medium">' + escapeHtml(message) + '</div>' +
            '<button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>' +
            '</div>';
        container.appendChild(toastEl);
        const toast = new bootstrap.Toast(toastEl, { delay: 4000 });
        toastEl.addEventListener('hidden.bs.toast', function () {
            toastEl.remove();
        });
        toast.show();
    }

    function getCardStatus(card) {
        if (card.delivery_status && STATUS_META[card.delivery_status]) {
            return card.delivery_status;
        }
        return card.is_delivered ? 'delivered' : 'pending';
    }

    function getFilteredCards() {
        const list = state.statusFilter === 'all'
            ? state.cards.slice()
            : state.cards.filter(function (card) { return getCardStatus(card) === state.statusFilter; });

        list.sort(function (a, b) {
            const pA = STATUS_META[getCardStatus(a)]?.priority ?? 9;
            const pB = STATUS_META[getCardStatus(b)]?.priority ?? 9;
            if (pA !== pB) {
                return pA - pB;
            }
            return Number(b.id) - Number(a.id);
        });

        return list;
    }

    function updateCounters() {
        if (state.hasAllStatusesLoaded) {
            let pending = 0;
            let hold = 0;
            let cancelled = 0;
            let delivered = 0;

            state.cards.forEach(function (card) {
                const status = getCardStatus(card);
                if (status === 'hold') {
                    hold += 1;
                } else if (status === 'cancelled') {
                    cancelled += 1;
                } else if (status === 'delivered') {
                    delivered += 1;
                } else {
                    pending += 1;
                }
            });

            state.counts = {
                pending: pending,
                hold: hold,
                cancelled: cancelled,
                delivered: delivered,
                all: pending + hold + cancelled + delivered,
            };
        }

        countPendingEl.textContent = String(state.counts.pending ?? 0);
        countHoldEl.textContent = String(state.counts.hold ?? 0);
        countCancelledEl.textContent = String(state.counts.cancelled ?? 0);
        countDeliveredEl.textContent = String(state.counts.delivered ?? 0);
        countAllEl.textContent = String(state.counts.all ?? 0);
    }

    function renderStatusMenu(card, status, isUpdating) {
        if (status !== 'pending' && status !== 'hold') {
            return '';
        }

        const primaryOption = status === 'pending'
            ? '<button type="button" class="dropdown-item token-status-dropdown-item" data-status-action data-token-id="' + escapeHtml(card.id) + '" data-target-status="hold">' +
                '<i class="bi bi-pause-circle-fill text-warning"></i>' +
                '<span>Hold</span>' +
              '</button>'
            : '<button type="button" class="dropdown-item token-status-dropdown-item" data-status-action data-token-id="' + escapeHtml(card.id) + '" data-target-status="pending">' +
                '<i class="bi bi-play-circle-fill text-primary"></i>' +
                '<span>Pending</span>' +
              '</button>';

        const cancelOption =
            '<button type="button" class="dropdown-item token-status-dropdown-item text-danger" data-status-action data-token-id="' + escapeHtml(card.id) + '" data-target-status="cancelled">' +
                '<i class="bi bi-x-circle-fill text-danger"></i>' +
                '<span>Cancelled</span>' +
            '</button>';

        return (
            '<div class="dropdown token-status-dropdown">' +
                '<button type="button" class="token-status-menu-btn" data-bs-toggle="dropdown" aria-expanded="false" title="Change status"' + (isUpdating ? ' disabled' : '') + '>' +
                    '<i class="bi bi-three-dots-vertical"></i>' +
                '</button>' +
                '<ul class="dropdown-menu dropdown-menu-end shadow-sm border-0 token-status-dropdown-menu">' +
                    '<li>' + primaryOption + '</li>' +
                    '<li>' + cancelOption + '</li>' +
                '</ul>' +
            '</div>'
        );
    }

    function renderFooterButton(card, status, isUpdating) {
        if (status === 'cancelled') {
            return (
                '<button type="button" class="btn w-100 token-action-btn btn-token-cancelled" disabled>' +
                    '<i class="bi bi-x-circle-fill me-1"></i> Cancelled' +
                '</button>'
            );
        }

        if (status === 'delivered') {
            return (
                '<button type="button" class="btn w-100 token-action-btn btn-token-delivered" data-status-action data-token-id="' + escapeHtml(card.id) + '" data-target-status="pending" title="Click to move back to Pending"' + (isUpdating ? ' disabled' : '') + '>' +
                    (isUpdating ? '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span> Updating...' : '<i class="bi bi-check-circle-fill me-1"></i> Delivered') +
                '</button>'
            );
        }

        const deliverBtnClass = status === 'hold' ? 'btn-token-hold' : 'btn-token-deliver';

        return (
            '<button type="button" class="btn w-100 token-action-btn ' + deliverBtnClass + '" data-status-action data-token-id="' + escapeHtml(card.id) + '" data-target-status="delivered" title="Mark token as Delivered"' + (isUpdating ? ' disabled' : '') + '>' +
                (isUpdating ? '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span> Updating...' : '<i class="bi bi-check2-circle me-1"></i> Mark as Delivered') +
            '</button>'
        );
    }

    function renderCard(card) {
        const status = getCardStatus(card);
        const meta = STATUS_META[status] || STATUS_META.pending;
        const isUpdating = state.inFlightUpdates.has(Number(card.id));

        const itemsHtml = Array.isArray(card.items) && card.items.length > 0
            ? card.items.map(function (item) {
                return (
                    '<div class="token-order-item">' +
                        '<span class="token-order-item-name">' + escapeHtml(item.name) + '</span>' +
                        '<span class="token-order-item-qty">x' + escapeHtml(item.qty) + '</span>' +
                    '</div>'
                );
            }).join('')
            : '<div class="text-secondary small py-2">No products found for this order.</div>';

        return (
            '<div class="col">' +
                '<article class="token-order-card ' + meta.cardClass + '" data-token-id="' + escapeHtml(card.id) + '">' +
                    '<div class="token-order-card-header">' +
                        '<div class="d-flex align-items-start justify-content-between gap-2">' +
                            '<div class="min-w-0">' +
                                '<button type="button" class="btn btn-link p-0 token-order-number text-decoration-none" data-token-url="' + escapeHtml(card.show_url) + '" data-token-number="' + escapeHtml(card.token_number) + '">' +
                                    escapeHtml(card.token_number) +
                                '</button>' +
                                '<div class="token-order-customer text-truncate" title="' + escapeHtml(card.customer_name) + '">' +
                                    escapeHtml(card.customer_name) +
                                '</div>' +
                            '</div>' +
                            '<div class="d-flex align-items-center gap-1 flex-shrink-0">' +
                                '<span class="token-status-badge ' + meta.badgeClass + '">' + meta.label + '</span>' +
                                renderStatusMenu(card, status, isUpdating) +
                            '</div>' +
                        '</div>' +
                        '<div class="token-order-meta">' +
                            '<span><i class="bi bi-telephone me-1"></i>' + escapeHtml(card.customer_mobile) + '</span>' +
                            '<span title="' + escapeHtml(card.issued_at) + '">' + escapeHtml(card.issued_at_human || card.issued_at) + '</span>' +
                        '</div>' +
                    '</div>' +
                    '<div class="token-order-card-body">' +
                        itemsHtml +
                    '</div>' +
                    '<div class="token-order-card-footer">' +
                        renderFooterButton(card, status, isUpdating) +
                    '</div>' +
                '</article>' +
            '</div>'
        );
    }

    function renderBoard() {
        const visibleCards = getFilteredCards();
        showingCountEl.textContent = String(visibleCards.length);

        if (visibleCards.length === 0) {
            gridEl.innerHTML = '';
            emptyEl.classList.remove('d-none');
            return;
        }

        emptyEl.classList.add('d-none');
        gridEl.innerHTML = visibleCards.map(renderCard).join('');
    }

    function hasOpenBoardInteraction() {
        const modalOpen = Boolean(confirmModalEl && confirmModalEl.classList.contains('show'));
        const dropdownOpen = Boolean(gridEl.querySelector('.dropdown-menu.show'));
        return modalOpen || dropdownOpen;
    }

    async function fetchFeed(manual) {
        if (state.isFetchingFeed || state.inFlightUpdates.size > 0 || !state.feedUrl) {
            return;
        }
        if (!manual && hasOpenBoardInteraction()) {
            return;
        }

        state.isFetchingFeed = true;
        if (manual && refreshBtn) {
            refreshBtn.disabled = true;
        }

        try {
            const params = new URLSearchParams();
            if (searchInputEl && searchInputEl.value.trim() !== '') {
                params.set('search', searchInputEl.value.trim());
            }
            if (eventSelectEl && eventSelectEl.value !== '') {
                params.set('event_id', eventSelectEl.value);
            }
            if (dateInputEl && dateInputEl.value !== '') {
                params.set('date', dateInputEl.value);
            }

            const url = state.feedUrl + (params.toString() ? '?' + params.toString() : '');
            const response = await fetch(url, {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });

            if (!response.ok) {
                throw new Error('Refresh failed (' + response.status + ')');
            }

            const data = await response.json();
            if (Array.isArray(data.tokens)) {
                state.cards = data.tokens;
                state.hasAllStatusesLoaded = true;
                if (data.counts) {
                    state.counts = data.counts;
                }
                updateCounters();
                renderBoard();
            }
            if (lastUpdatedEl && data.refreshed_at) {
                lastUpdatedEl.textContent = 'Last synced ' + data.refreshed_at;
            }
        } catch (err) {
            if (manual) {
                notify(err?.message || 'Unable to refresh orders.', 'danger');
            }
        } finally {
            state.isFetchingFeed = false;
            state.countdownSeconds = 30;
            if (countdownTextEl) {
                countdownTextEl.textContent = 'Auto Refreshing in 30s';
            }
            if (manual && refreshBtn) {
                refreshBtn.disabled = false;
            }
        }
    }

    async function updateTokenStatus(tokenId, targetStatus) {
        const card = state.cards.find(function (c) { return Number(c.id) === tokenId; });
        const updateUrl = card?.update_url;

        if (!tokenId || !updateUrl || !targetStatus || state.inFlightUpdates.has(tokenId)) {
            return;
        }

        const prevStatus = getCardStatus(card);
        state.inFlightUpdates.add(tokenId);
        renderBoard();

        try {
            const response = await fetch(updateUrl, {
                method: 'PATCH',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify({ delivery_status: targetStatus }),
            });

            const data = await response.json().catch(function () { return {}; });
            if (!response.ok) {
                const msg = data?.errors?.delivery_status?.[0] || data?.message || 'Unable to update token status.';
                throw new Error(msg);
            }

            if (data.token) {
                const idx = state.cards.findIndex(function (c) { return Number(c.id) === tokenId; });
                if (idx !== -1) {
                    state.cards[idx] = data.token;
                }
            }

            if (!state.hasAllStatusesLoaded && prevStatus !== targetStatus) {
                state.counts[prevStatus] = Math.max(0, Number(state.counts[prevStatus] || 0) - 1);
                state.counts[targetStatus] = Number(state.counts[targetStatus] || 0) + 1;
            }

            updateCounters();
            notify(data.message || 'Token status updated.', 'success');
        } catch (err) {
            notify(err?.message || 'Failed to update token status.', 'danger');
        } finally {
            state.inFlightUpdates.delete(tokenId);
            renderBoard();
        }
    }

    function openConfirmModal(tokenId, targetStatus) {
        const card = state.cards.find(function (c) { return Number(c.id) === tokenId; });
        const config = CONFIRM_CONFIG[targetStatus];
        if (!card || !config) {
            return;
        }

        if (!confirmModal || !confirmSubmitBtn) {
            updateTokenStatus(tokenId, targetStatus);
            return;
        }

        state.pendingConfirmAction = { tokenId: tokenId, targetStatus: targetStatus };
        confirmIconEl.className = config.iconClass;
        confirmHeadingEl.textContent = config.heading;
        confirmMessageEl.textContent = config.message;
        confirmTokenEl.textContent = card.token_number || '';
        confirmCustomerEl.textContent = card.customer_name || '';
        confirmSubmitBtn.textContent = config.btnText;
        confirmSubmitBtn.className = 'btn token-confirm-btn ' + config.btnClass;
        confirmModal.show();
    }

    confirmSubmitBtn?.addEventListener('click', function () {
        if (!state.pendingConfirmAction) {
            return;
        }
        const action = state.pendingConfirmAction;
        state.pendingConfirmAction = null;
        confirmModal?.hide();
        updateTokenStatus(action.tokenId, action.targetStatus);
    });

    confirmModalEl?.addEventListener('hidden.bs.modal', function () {
        state.pendingConfirmAction = null;
    });

    tabButtons.forEach(function (btn) {
        btn.addEventListener('click', function () {
            const nextStatus = btn.getAttribute('data-status-tab') || 'all';
            state.statusFilter = nextStatus;
            if (statusInputEl) {
                statusInputEl.value = nextStatus;
            }
            tabButtons.forEach(function (item) {
                item.classList.toggle('active', item === btn);
            });
            renderBoard();

            if (!state.hasAllStatusesLoaded) {
                fetchFeed(false);
            }
        });
    });

    gridEl.addEventListener('click', function (event) {
        const actionBtn = event.target.closest('[data-status-action]');
        if (!actionBtn) {
            return;
        }

        const tokenId = Number(actionBtn.getAttribute('data-token-id'));
        const targetStatus = actionBtn.getAttribute('data-target-status');
        if (!tokenId || !targetStatus) {
            return;
        }

        openConfirmModal(tokenId, targetStatus);
    });

    refreshBtn?.addEventListener('click', function () {
        fetchFeed(true);
    });

    window.setInterval(function () {
        if (document.hidden || state.isFetchingFeed || hasOpenBoardInteraction()) {
            return;
        }
        state.countdownSeconds -= 1;
        if (state.countdownSeconds <= 0) {
            fetchFeed(false);
            return;
        }
        if (countdownTextEl) {
            countdownTextEl.textContent = 'Auto Refreshing in ' + state.countdownSeconds + 's';
        }
    }, 1000);

    updateCounters();
    renderBoard();
});
</script>
@endpush
