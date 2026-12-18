@extends('admin.layouts.app')

@section('title', 'Assign Events — ' . $user->name)
@section('page-title', 'Assign Events / Stalls')
@section('page-subtitle', $user->name . ' (' . $user->email . ')')

@section('content')
@php
    $fromShow = request()->query('redirect') === 'show';
    $backUrl = $fromShow ? route('admin.users.show', $user) : route('admin.users.index');
    $rawSelected = old('_token') !== null ? old('event_ids', []) : $assignedEventIds;
    $selectedEventIds = collect(is_array($rawSelected) ? $rawSelected : [])
        ->map(fn ($id): int => (int) $id)
        ->filter(fn (int $id): bool => $id > 0)
        ->values()
        ->all();
@endphp

<form method="POST" action="{{ route('admin.users.assign-events', $user) }}">
    @csrf
    @method('PATCH')
    @if ($fromShow)
        <input type="hidden" name="_redirect_to" value="show">
    @endif

    <div class="saas-card overflow-hidden">
        <!-- Handler Summary Header -->
        <div class="saas-card-body border-bottom bg-light bg-opacity-50 py-2 px-3">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                <div class="d-flex align-items-center gap-2">
                    <a href="{{ $backUrl }}" class="btn btn-sm btn-light border btn-icon" title="Back" aria-label="Back">
                        <i class="bi bi-arrow-left"></i>
                    </a>
                    <span class="rounded-circle bg-primary text-white d-inline-flex align-items-center justify-content-center fw-bold flex-shrink-0" style="width: 32px; height: 32px; font-size: 0.8rem;">
                        {{ strtoupper(substr($user->name, 0, 1)) }}
                    </span>
                    <div>
                        <div class="fw-semibold small text-dark">
                            {{ $user->name }}
                            <span class="badge-soft badge-soft-primary ms-1">Stall Handler</span>
                            @if (! $user->is_active)
                                <span class="badge-soft badge-soft-secondary ms-1">Inactive</span>
                            @endif
                        </div>
                        <div class="text-secondary" style="font-size: 0.74rem;">
                            {{ $user->email }}@if ($user->phone) &bull; {{ $user->phone }}@endif
                        </div>
                    </div>
                </div>
                <div class="d-flex gap-2">
                    <a href="{{ route('admin.users.show', $user) }}" class="btn btn-sm btn-outline-secondary">
                        <i class="bi bi-eye me-1"></i> View Details
                    </a>
                    <a href="{{ route('admin.users.edit', $user) }}" class="btn btn-sm btn-outline-primary">
                        <i class="bi bi-pencil me-1"></i> Edit User
                    </a>
                </div>
            </div>
        </div>

        <!-- Card Header -->
        <div class="saas-card-header flex-wrap gap-2">
            <div>
                <h3 class="h6 fw-bold mb-0">
                    <i class="bi bi-geo-alt-fill me-1 text-primary"></i> Assigned City Events / Stalls (Multi-Stall Scope)
                </h3>
                <div class="text-secondary" style="font-size: 0.76rem;">
                    Select one or more stalls/events this handler can access. Previously handled events remain saved in their history.
                </div>
            </div>
            <span class="badge-soft badge-soft-primary" id="selectedEventsCountBadge">No stall selected</span>
        </div>

        @if (! $user->is_active)
            <div class="px-3 py-2 border-bottom bg-warning-subtle bg-opacity-25 text-dark small d-flex align-items-center gap-2">
                <i class="bi bi-info-circle-fill text-warning"></i>
                <span>This stall handler account is currently <strong>Inactive</strong>. Assigning at least one active event will automatically reactivate their account.</span>
            </div>
        @endif

        <!-- Search, Status Filter & Clear Bar -->
        <div class="saas-card-body border-bottom py-2 px-3 bg-light bg-opacity-50">
            <div class="d-flex flex-nowrap align-items-center gap-2">
                <div class="input-group input-group-sm flex-grow-1 w-auto" style="min-width: 0;">
                    <span class="input-group-text bg-white"><i class="bi bi-search text-secondary"></i></span>
                    <input type="search" id="userEventSearchInput" class="form-control" placeholder="Filter events by name, city, or code...">
                </div>
                <select id="userEventStatusFilter" class="form-select form-select-sm flex-shrink-0" data-no-search style="width: auto; min-width: 112px;" aria-label="Filter by status">
                    <option value="all">All Status</option>
                    <option value="active">Active</option>
                    <option value="inactive">Inactive</option>
                </select>
                <button type="button" class="btn btn-sm btn-outline-primary flex-shrink-0" id="selectVisibleUserEventsBtn">
                    <i class="bi bi-check2-square me-1"></i>Select Visible
                </button>
                <button type="button" class="btn btn-sm btn-outline-secondary flex-shrink-0" id="clearAllUserEventsBtn">
                    <i class="bi bi-x-circle me-1"></i>Clear All
                </button>
            </div>
        </div>

        <!-- Paginated Multi-Select Event List (10 per page) -->
        <div class="saas-card-body p-0">
            @if ($events->isEmpty())
                <div class="text-center py-5 px-3 text-secondary">
                    <i class="bi bi-calendar-x fs-2 d-block mb-2 opacity-50"></i>
                    <div class="fw-semibold text-dark">No events created yet</div>
                    <div class="small mt-1">
                        Create an event first in <a href="{{ route('admin.events.create') }}">Event Management</a>, then assign it here.
                    </div>
                </div>
            @else
                <div class="list-group list-group-flush" id="userEventsList">
                    @foreach ($events as $ev)
                        @php($isChecked = in_array((int) $ev->id, $selectedEventIds, true))
                        <div
                            class="list-group-item user-event-row py-2 px-3 d-flex align-items-center justify-content-between gap-3"
                            style="min-height: 56px;"
                            data-event-search="{{ strtolower($ev->name . ' ' . $ev->place . ' ' . ($ev->code ?? '')) }}"
                            data-event-status="{{ $ev->is_active ? 'active' : 'inactive' }}"
                        >
                            <div class="form-check d-flex align-items-center gap-2 mb-0 min-w-0 flex-grow-1">
                                <input
                                    class="form-check-input user-event-checkbox flex-shrink-0 mt-0"
                                    type="checkbox"
                                    name="event_ids[]"
                                    value="{{ $ev->id }}"
                                    id="assign_event_{{ $ev->id }}"
                                    {{ $isChecked ? 'checked' : '' }}
                                >
                                <label class="form-check-label d-flex align-items-center gap-2 min-w-0 flex-grow-1" style="cursor: pointer;" for="assign_event_{{ $ev->id }}">
                                    <div class="rounded-2 border bg-light d-flex align-items-center justify-content-center flex-shrink-0 text-primary" style="width: 38px; height: 38px;">
                                        <i class="bi bi-calendar-event"></i>
                                    </div>
                                    <div class="min-w-0">
                                        <div class="fw-semibold text-truncate small text-dark">
                                            {{ $ev->name }}
                                            @if ($ev->is_active)
                                                <span class="badge-soft badge-soft-success ms-1">Active</span>
                                            @else
                                                <span class="badge-soft badge-soft-secondary ms-1">Inactive</span>
                                            @endif
                                        </div>
                                        <div class="text-secondary text-truncate" style="font-size: 0.74rem;">
                                            {{ $ev->place }}@if ($ev->code) &bull; {{ $ev->code }}@endif
                                        </div>
                                    </div>
                                </label>
                            </div>

                            <div class="flex-shrink-0">
                                <span class="badge-soft badge-soft-success user-event-assigned-badge {{ $isChecked ? '' : 'd-none' }}">
                                    <i class="bi bi-check-circle-fill me-1"></i>Assigned
                                </span>
                                <span class="text-secondary small user-event-unselected-label {{ $isChecked ? 'd-none' : '' }}">Not assigned</span>
                            </div>
                        </div>
                    @endforeach
                </div>
                <div id="userEventsEmptyFilter" class="text-center py-4 text-secondary small d-none">
                    No events match your filter.
                </div>
            @endif
        </div>

        <div id="userEventsPaginationWrap" class="saas-card-body border-top py-2 px-3 d-none">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                <div id="userEventsPaginationInfo" class="small text-secondary"></div>
                <nav aria-label="Event assignment pagination">
                    <ul id="userEventsPaginationList" class="pagination pagination-sm mb-0"></ul>
                </nav>
            </div>
        </div>

        @error('event_id')
            <div class="px-3 py-2 text-danger small border-top bg-danger-subtle bg-opacity-10">{{ $message }}</div>
        @enderror
        @error('event_ids')
            <div class="px-3 py-2 text-danger small border-top bg-danger-subtle bg-opacity-10">{{ $message }}</div>
        @enderror
        @error('event_ids.*')
            <div class="px-3 py-2 text-danger small border-top bg-danger-subtle bg-opacity-10">{{ $message }}</div>
        @enderror

        <div class="saas-card-body border-top d-flex justify-content-end gap-2 bg-light bg-opacity-50 py-2 px-3">
            <a href="{{ $backUrl }}" class="btn btn-sm btn-outline-secondary">Cancel</a>
            <button type="submit" class="btn btn-sm btn-primary px-3">
                <i class="bi bi-check2-circle me-1"></i> Save Assignments
            </button>
        </div>
    </div>
</form>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const PAGE_SIZE = 10;
    const countBadge = document.getElementById('selectedEventsCountBadge');
    const searchInput = document.getElementById('userEventSearchInput');
    const statusFilter = document.getElementById('userEventStatusFilter');
    const emptyFilterEl = document.getElementById('userEventsEmptyFilter');
    const clearAllBtn = document.getElementById('clearAllUserEventsBtn');
    const selectVisibleBtn = document.getElementById('selectVisibleUserEventsBtn');
    const paginationWrap = document.getElementById('userEventsPaginationWrap');
    const paginationInfo = document.getElementById('userEventsPaginationInfo');
    const paginationList = document.getElementById('userEventsPaginationList');
    const eventRows = Array.from(document.querySelectorAll('.user-event-row'));
    let currentPage = 1;

    function syncAllRows() {
        let selectedCount = 0;
        eventRows.forEach(function (row) {
            const checkbox = row.querySelector('.user-event-checkbox');
            const assignedBadge = row.querySelector('.user-event-assigned-badge');
            const unselectedLabel = row.querySelector('.user-event-unselected-label');
            const checked = !!checkbox?.checked;
            if (checked) selectedCount++;

            if (assignedBadge) {
                assignedBadge.classList.toggle('d-none', !checked);
            }
            if (unselectedLabel) {
                unselectedLabel.classList.toggle('d-none', checked);
            }

            row.classList.toggle('bg-primary-subtle', checked);
            row.classList.toggle('bg-opacity-10', checked);
        });

        if (countBadge) {
            if (selectedCount === 0) {
                countBadge.textContent = 'No stall selected';
            } else if (selectedCount === 1) {
                countBadge.textContent = '1 stall selected';
            } else {
                countBadge.textContent = selectedCount + ' stalls selected';
            }
        }
    }

    function renderPagination(totalFiltered, totalPages, startIdx, shownCount) {
        if (!paginationWrap || !paginationInfo || !paginationList) return;

        if (totalFiltered === 0) {
            paginationWrap.classList.add('d-none');
            paginationInfo.textContent = '';
            paginationList.innerHTML = '';
            return;
        }

        paginationWrap.classList.remove('d-none');
        const from = startIdx + 1;
        const to = startIdx + shownCount;
        paginationInfo.textContent = `Showing ${from}–${to} of ${totalFiltered}`;
        paginationList.innerHTML = '';

        if (totalPages <= 1) {
            return;
        }

        function createPageItem(label, targetPage, disabled, active) {
            const li = document.createElement('li');
            li.className = 'page-item' + (disabled ? ' disabled' : '') + (active ? ' active' : '');

            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'page-link';
            btn.textContent = label;
            if (!disabled && !active) {
                btn.addEventListener('click', function () {
                    currentPage = targetPage;
                    applyFiltersAndPagination(false);
                });
            }
            li.appendChild(btn);
            return li;
        }

        paginationList.appendChild(createPageItem('‹', currentPage - 1, currentPage <= 1, false));
        for (let p = 1; p <= totalPages; p++) {
            paginationList.appendChild(createPageItem(String(p), p, false, p === currentPage));
        }
        paginationList.appendChild(createPageItem('›', currentPage + 1, currentPage >= totalPages, false));
    }

    function applyFiltersAndPagination(resetPage = false) {
        if (resetPage) {
            currentPage = 1;
        }

        const query = (searchInput?.value || '').trim().toLowerCase();
        const status = statusFilter?.value || 'all';

        const matchingRows = eventRows.filter(function (row) {
            const matchSearch = !query || (row.getAttribute('data-event-search') || '').includes(query);
            const matchStatus = status === 'all' || (row.getAttribute('data-event-status') || '') === status;
            return matchSearch && matchStatus;
        });

        const totalFiltered = matchingRows.length;
        const totalPages = Math.max(1, Math.ceil(totalFiltered / PAGE_SIZE));
        currentPage = Math.min(Math.max(1, currentPage), totalPages);

        const startIdx = (currentPage - 1) * PAGE_SIZE;
        const endIdx = startIdx + PAGE_SIZE;
        const pageSet = new Set(matchingRows.slice(startIdx, endIdx));

        eventRows.forEach(function (row) {
            row.classList.toggle('d-none', !pageSet.has(row));
        });

        emptyFilterEl?.classList.toggle('d-none', totalFiltered > 0 || eventRows.length === 0);
        renderPagination(totalFiltered, totalPages, startIdx, pageSet.size);
    }

    eventRows.forEach(function (row) {
        const checkbox = row.querySelector('.user-event-checkbox');
        checkbox?.addEventListener('change', syncAllRows);
    });

    syncAllRows();
    applyFiltersAndPagination(true);

    searchInput?.addEventListener('input', function () {
        applyFiltersAndPagination(true);
    });

    statusFilter?.addEventListener('change', function () {
        applyFiltersAndPagination(true);
    });

    selectVisibleBtn?.addEventListener('click', function () {
        eventRows.forEach(function (row) {
            if (!row.classList.contains('d-none')) {
                const checkbox = row.querySelector('.user-event-checkbox');
                if (checkbox) {
                    checkbox.checked = true;
                }
            }
        });
        syncAllRows();
    });

    clearAllBtn?.addEventListener('click', function () {
        eventRows.forEach(function (row) {
            const checkbox = row.querySelector('.user-event-checkbox');
            if (checkbox) {
                checkbox.checked = false;
            }
        });
        syncAllRows();
    });
});
</script>
@endpush
