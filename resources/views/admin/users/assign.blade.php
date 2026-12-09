@extends('admin.layouts.app')

@section('title', 'Assign Events — ' . $user->name)
@section('page-title', 'Assign Events / Stalls')
@section('page-subtitle', $user->name . ' (' . $user->email . ')')

@section('content')
@php
    $fromShow = request()->query('redirect') === 'show';
    $backUrl = $fromShow ? route('admin.users.show', $user) : route('admin.users.index');
    $selectedIds = array_map('intval', old('event_ids', $assignedEventIds));
@endphp

<div class="mb-2 d-flex justify-content-between align-items-center gap-2 flex-wrap">
    <a href="{{ $backUrl }}" class="btn btn-sm btn-light border">
        <i class="bi bi-arrow-left me-1"></i> Back
    </a>
    <div class="d-flex gap-2">
        <a href="{{ route('admin.users.show', $user) }}" class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-eye me-1"></i> View Details
        </a>
        <a href="{{ route('admin.users.edit', $user) }}" class="btn btn-sm btn-outline-primary">
            <i class="bi bi-pencil me-1"></i> Edit User
        </a>
    </div>
</div>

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
            </div>
        </div>

        <!-- Card Header -->
        <div class="saas-card-header flex-wrap gap-2">
            <div>
                <h3 class="h6 fw-bold mb-0">
                    <i class="bi bi-geo-alt-fill me-1 text-primary"></i> Assigned City Events (Stall Handler Scope)
                </h3>
                <div class="text-secondary" style="font-size: 0.76rem;">
                    Stall Handlers can only view orders, tokens, spot auto-print queue, and sales for their assigned event(s). Previously handled events remain saved in their history.
                </div>
            </div>
            <span class="badge-soft badge-soft-primary" id="selectedEventsCountBadge">0 selected</span>
        </div>

        <!-- Search & Quick Selection Bar -->
        <div class="saas-card-body border-bottom py-2 px-3 bg-light bg-opacity-50">
            <div class="d-flex flex-wrap align-items-center gap-2">
                <div class="input-group input-group-sm flex-grow-1">
                    <span class="input-group-text bg-white"><i class="bi bi-search text-secondary"></i></span>
                    <input type="search" id="userEventSearchInput" class="form-control" placeholder="Filter events by name, city, or code...">
                </div>
                <button type="button" class="btn btn-sm btn-outline-primary" id="selectAllUserEventsBtn">
                    <i class="bi bi-check2-all me-1"></i>Select All
                </button>
                <button type="button" class="btn btn-sm btn-outline-secondary" id="clearAllUserEventsBtn">
                    Clear
                </button>
            </div>
        </div>

        <!-- Scrollable Event Checklist (shows ~5 items, then scrolls) -->
        <div class="saas-card-body p-0" style="max-height: 285px; overflow-y: auto;">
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
                        @php($isChecked = in_array((int) $ev->id, $selectedIds, true))
                        <div
                            class="list-group-item user-event-row py-2 px-3 d-flex align-items-center justify-content-between gap-3"
                            style="min-height: 56px;"
                            data-event-search="{{ strtolower($ev->name . ' ' . $ev->place . ' ' . ($ev->code ?? '')) }}"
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
                                            @if (! $ev->is_active)
                                                <span class="badge-soft badge-soft-secondary ms-1">Ended</span>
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
                    No events match your search.
                </div>
            @endif
        </div>

        @error('event_ids')
            <div class="px-3 py-2 text-danger small border-top bg-danger-subtle bg-opacity-10">{{ $message }}</div>
        @enderror
        @error('event_ids.*')
            <div class="px-3 py-2 text-danger small border-top bg-danger-subtle bg-opacity-10">{{ $message }}</div>
        @enderror

        <div class="saas-card-body border-top d-flex justify-content-end gap-2 bg-light bg-opacity-50">
            <a href="{{ $backUrl }}" class="btn btn-outline-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary px-4">
                <i class="bi bi-check2-circle me-1"></i> Save Assignment
            </button>
        </div>
    </div>
</form>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const countBadge = document.getElementById('selectedEventsCountBadge');
    const searchInput = document.getElementById('userEventSearchInput');
    const emptyFilterEl = document.getElementById('userEventsEmptyFilter');
    const selectAllBtn = document.getElementById('selectAllUserEventsBtn');
    const clearAllBtn = document.getElementById('clearAllUserEventsBtn');
    const eventRows = Array.from(document.querySelectorAll('.user-event-row'));

    function syncRowState(row) {
        const checkbox = row.querySelector('.user-event-checkbox');
        const assignedBadge = row.querySelector('.user-event-assigned-badge');
        const unselectedLabel = row.querySelector('.user-event-unselected-label');
        const checked = !!checkbox?.checked;

        if (assignedBadge) {
            assignedBadge.classList.toggle('d-none', !checked);
        }
        if (unselectedLabel) {
            unselectedLabel.classList.toggle('d-none', checked);
        }

        row.classList.toggle('bg-primary-subtle', checked);
        row.classList.toggle('bg-opacity-10', checked);
    }

    function updateSelectedCount() {
        if (!countBadge) return;
        const checkedCount = eventRows.filter((row) => row.querySelector('.user-event-checkbox')?.checked).length;
        countBadge.textContent = checkedCount + ' selected';
    }

    eventRows.forEach(function (row) {
        const checkbox = row.querySelector('.user-event-checkbox');
        syncRowState(row);

        checkbox?.addEventListener('change', function () {
            syncRowState(row);
            updateSelectedCount();
        });
    });

    updateSelectedCount();

    searchInput?.addEventListener('input', function () {
        const query = (searchInput.value || '').trim().toLowerCase();
        let visible = 0;

        eventRows.forEach(function (row) {
            const match = !query || (row.getAttribute('data-event-search') || '').includes(query);
            row.classList.toggle('d-none', !match);
            if (match) visible++;
        });

        emptyFilterEl?.classList.toggle('d-none', visible > 0 || eventRows.length === 0);
    });

    selectAllBtn?.addEventListener('click', function () {
        eventRows.forEach(function (row) {
            if (row.classList.contains('d-none')) return;
            const checkbox = row.querySelector('.user-event-checkbox');
            if (checkbox && !checkbox.checked) {
                checkbox.checked = true;
                syncRowState(row);
            }
        });
        updateSelectedCount();
    });

    clearAllBtn?.addEventListener('click', function () {
        eventRows.forEach(function (row) {
            if (row.classList.contains('d-none')) return;
            const checkbox = row.querySelector('.user-event-checkbox');
            if (checkbox && checkbox.checked) {
                checkbox.checked = false;
                syncRowState(row);
            }
        });
        updateSelectedCount();
    });
});
</script>
@endpush
