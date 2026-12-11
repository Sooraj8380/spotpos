@extends('admin.layouts.app')

@section('title', $user->name . ' — Stall Handler Details')
@section('page-title', $user->name)
@section('page-subtitle', ($user->isSuperAdmin() ? (\App\Models\User::ADMIN_ROLES[$user->role] ?? 'Administrator') : 'Stall Handler') . ' • ' . $user->email)

@section('content')
@php
    $initials = collect(preg_split('/\s+/', trim($user->name)))
        ->filter()
        ->take(2)
        ->map(fn ($part) => strtoupper(mb_substr($part, 0, 1)))
        ->implode('') ?: strtoupper(mb_substr($user->name, 0, 1));
    $currentAssignedEvents = $handledEvents->filter(fn ($ev) => (bool) ($ev->pivot->is_active ?? false))->values();
@endphp

{{-- Top Card: Handler Profile Identity & All Details in One Row --}}
<div class="saas-card overflow-hidden mb-3">
    <div class="saas-card-header flex-wrap gap-3 bg-white">
        <div class="d-flex align-items-center gap-3">
            <a href="{{ route('admin.users.index') }}" class="btn btn-sm btn-light border btn-icon" title="Back" aria-label="Back">
                <i class="bi bi-arrow-left"></i>
            </a>
            <div
                class="rounded-circle text-white d-inline-flex align-items-center justify-content-center fw-bold flex-shrink-0 shadow-sm"
                style="width: 44px; height: 44px; font-size: 1rem; background: linear-gradient(135deg, #4f46e5, #6366f1);"
            >
                {{ $initials }}
            </div>
            <div>
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <h3 class="h6 fw-bold mb-0 text-dark">{{ $user->name }}</h3>
                    @if ($user->isSuperAdmin())
                        <span class="badge-soft badge-soft-purple">
                            <i class="bi bi-shield-fill-check"></i> {{ \App\Models\User::ADMIN_ROLES[$user->role] ?? ucfirst($user->role) }}
                        </span>
                    @else
                        <span class="badge-soft badge-soft-primary">
                            <i class="bi bi-shop-window"></i> Stall Handler
                        </span>
                    @endif

                    @if ($user->role !== \App\Models\User::ROLE_ADMIN)
                        @if ($user->isLockedOut())
                            <span class="badge-soft badge-soft-danger"><i class="bi bi-lock-fill"></i> Locked</span>
                        @elseif ($user->is_active)
                            <span class="badge-soft badge-soft-success"><i class="bi bi-check-circle-fill"></i> Active</span>
                        @else
                            <span class="badge-soft badge-soft-secondary"><i class="bi bi-pause-circle-fill"></i> Inactive</span>
                        @endif
                    @endif
                </div>
                <div class="text-secondary mt-1" style="font-size: 0.76rem;">
                    Handler Profile &bull; ID #{{ $user->id }}
                </div>
            </div>
        </div>

        <div class="d-flex align-items-center gap-2 ms-auto">
            <a href="{{ route('admin.users.edit', [$user, 'redirect' => 'show']) }}" class="btn btn-sm btn-outline-primary">
                <i class="bi bi-pencil me-1"></i> Edit
            </a>
            @if ($user->role === \App\Models\User::ROLE_STAFF)
                <a href="{{ route('admin.users.assign', [$user, 'redirect' => 'show']) }}" class="btn btn-sm btn-primary">
                    <i class="bi bi-geo-alt me-1"></i> Assign Stall
                </a>
            @endif
        </div>
    </div>

    {{-- All Handler Details in the Same Row --}}
    <div class="p-3 bg-light bg-opacity-50">
        <div class="row g-2 row-cols-1 row-cols-sm-2 row-cols-lg-4">
            <div class="col">
                <div class="p-2 px-3 bg-white border rounded-3 h-100 d-flex flex-column justify-content-center">
                    <div class="text-secondary text-uppercase fw-bold mb-1" style="font-size: 0.68rem; letter-spacing: 0.05em;">
                        <i class="bi bi-envelope me-1 text-primary"></i>Email Address
                    </div>
                    <div class="small fw-semibold text-dark text-truncate" title="{{ $user->email }}">{{ $user->email }}</div>
                </div>
            </div>

            <div class="col">
                <div class="p-2 px-3 bg-white border rounded-3 h-100 d-flex flex-column justify-content-center">
                    <div class="text-secondary text-uppercase fw-bold mb-1" style="font-size: 0.68rem; letter-spacing: 0.05em;">
                        <i class="bi bi-telephone me-1 text-primary"></i>Phone Number
                    </div>
                    <div class="small fw-semibold font-monospace text-dark text-truncate">{{ $user->phone ?: 'Not provided' }}</div>
                </div>
            </div>

            <div class="col">
                <div class="p-2 px-3 bg-white border rounded-3 h-100 d-flex flex-column justify-content-center">
                    <div class="text-secondary text-uppercase fw-bold mb-1" style="font-size: 0.68rem; letter-spacing: 0.05em;">
                        <i class="bi bi-calendar3 me-1 text-primary"></i>Member Since
                    </div>
                    <div class="small fw-semibold text-dark text-truncate">{{ $user->created_at ? $user->created_at->format('d M Y') : '—' }}</div>
                </div>
            </div>

            <div class="col">
                @if ($user->isSuperAdmin())
                    <div class="p-2 px-3 rounded-3 border h-100 d-flex flex-column justify-content-center" style="background: #f5f3ff; border-color: #ddd6fe !important;">
                        <div class="text-uppercase fw-bold mb-1" style="font-size: 0.68rem; letter-spacing: 0.05em; color: #6d28d9;">
                            <i class="bi bi-globe2 me-1"></i>Access Scope
                        </div>
                        <div class="small fw-semibold text-dark text-truncate">All Active &amp; Past Stalls</div>
                    </div>
                @elseif ($currentAssignedEvents->isNotEmpty())
                    <div class="p-2 px-3 rounded-3 border h-100 d-flex flex-column justify-content-center" style="background: #eef2ff; border-color: #c7d2fe !important;">
                        <div class="d-flex justify-content-between align-items-center gap-1 mb-1">
                            <span class="text-uppercase fw-bold text-truncate" style="font-size: 0.68rem; letter-spacing: 0.05em; color: #4338ca;">
                                <i class="bi bi-pin-angle-fill me-1"></i>{{ $currentAssignedEvents->count() === 1 ? 'Current Stall' : 'Current Stalls (' . $currentAssignedEvents->count() . ')' }}
                            </span>
                            <span class="badge-soft badge-soft-success" style="font-size: 0.65rem; padding: 0.1rem 0.45rem;">Active</span>
                        </div>
                        @if ($currentAssignedEvents->count() === 1)
                            @php($onlyStall = $currentAssignedEvents->first())
                            <a href="{{ route('admin.events.show', $onlyStall) }}" class="small fw-bold text-dark text-decoration-none d-block text-truncate" title="{{ $onlyStall->name }}">
                                {{ $onlyStall->name }}
                            </a>
                            <div class="text-secondary text-truncate" style="font-size: 0.72rem;">
                                {{ $onlyStall->place }}@if ($onlyStall->code) &bull; <span class="font-monospace">{{ $onlyStall->code }}</span>@endif
                            </div>
                        @else
                            <div class="d-flex flex-wrap gap-1">
                                @foreach ($currentAssignedEvents->take(3) as $assignedEv)
                                    <a href="{{ route('admin.events.show', $assignedEv) }}" class="badge-soft badge-soft-info text-decoration-none text-truncate" style="max-width: 100%;" title="{{ $assignedEv->name }} ({{ $assignedEv->place }})">
                                        {{ $assignedEv->name }}
                                    </a>
                                @endforeach
                                @if ($currentAssignedEvents->count() > 3)
                                    <span class="badge-soft badge-soft-secondary">+{{ $currentAssignedEvents->count() - 3 }} more</span>
                                @endif
                            </div>
                        @endif
                    </div>
                @else
                    <div class="p-2 px-3 bg-white border rounded-3 h-100 d-flex flex-column justify-content-center">
                        <div class="text-secondary text-uppercase fw-bold mb-1" style="font-size: 0.68rem; letter-spacing: 0.05em;">
                            <i class="bi bi-pin-angle me-1 text-primary"></i>Current Stall
                        </div>
                        <div class="d-flex align-items-center justify-content-between gap-2">
                            <span class="small fw-semibold text-secondary text-truncate">Not Assigned</span>
                            <a href="{{ route('admin.users.assign', [$user, 'redirect' => 'show']) }}" class="small fw-semibold text-decoration-none flex-shrink-0">
                                Assign
                            </a>
                        </div>
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>

{{-- Handled Stalls / Events History Card (Full Width Table) --}}
<div class="saas-card overflow-hidden">
    <div class="saas-card-header flex-wrap gap-2">
        <div>
            <h4 class="h6 fw-bold mb-0">
                <i class="bi bi-calendar-range me-1 text-primary"></i> Stalls / Events Handled
            </h4>
            <div class="text-secondary" style="font-size: 0.75rem;">
                Complete assignment timeline and stall performance summary
            </div>
        </div>
        <span class="badge-soft badge-soft-primary">{{ $handledEvents->count() }} {{ \Illuminate\Support\Str::plural('record', $handledEvents->count()) }}</span>
    </div>

    @if ($user->isSuperAdmin() && $handledEvents->isEmpty())
        <div class="saas-card-body">
            <div class="border rounded-3 text-center py-5 px-3 text-secondary bg-light bg-opacity-50">
                <i class="bi bi-shield-check fs-2 d-block mb-2 opacity-50 text-primary"></i>
                <div class="fw-semibold text-dark">Global Administrator Access</div>
                <div class="small mt-1">
                    This user has global access across all events and stalls without needing individual stall assignments.
                </div>
            </div>
        </div>
    @else
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 w-100">
                <thead>
                    <tr>
                        <th>Event / Stall</th>
                        <th class="text-nowrap">City / Place</th>
                        <th class="text-nowrap">Assignment</th>
                        <th class="text-nowrap">Assigned Period</th>
                        <th class="text-center text-nowrap">Orders</th>
                        <th class="text-end text-nowrap">Paid Revenue</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($handledEvents as $ev)
                        @php($isCurrent = (bool) ($ev->pivot->is_active ?? false))
                        @php($assignedAt = $ev->pivot->assigned_at ? \Carbon\Carbon::parse($ev->pivot->assigned_at) : null)
                        @php($unassignedAt = $ev->pivot->unassigned_at ? \Carbon\Carbon::parse($ev->pivot->unassigned_at) : null)
                        <tr class="{{ $isCurrent ? 'bg-primary-subtle bg-opacity-10' : '' }}">
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <span class="rounded-2 border bg-light d-inline-flex align-items-center justify-content-center flex-shrink-0 {{ $isCurrent ? 'text-primary border-primary-subtle' : 'text-secondary' }}" style="width: 34px; height: 34px;">
                                        <i class="bi bi-calendar-event"></i>
                                    </span>
                                    <div class="min-w-0">
                                        <a href="{{ route('admin.events.show', $ev) }}" class="fw-semibold text-decoration-none text-dark d-block text-truncate">
                                            {{ $ev->name }}
                                        </a>
                                        <div class="d-flex align-items-center gap-2 flex-wrap mt-1">
                                            <span class="font-monospace text-secondary" style="font-size: 0.75rem;">{{ $ev->code }}</span>
                                            @if (! $ev->is_active)
                                                <span class="badge-soft badge-soft-secondary">Event Ended</span>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            </td>
                            <td class="small text-dark text-nowrap">
                                <i class="bi bi-geo-alt text-secondary me-1"></i>{{ $ev->place }}
                            </td>
                            <td class="text-nowrap">
                                @if ($isCurrent)
                                    <span class="badge-soft badge-soft-success"><i class="bi bi-check-circle-fill"></i> Currently Assigned</span>
                                @else
                                    <span class="badge-soft badge-soft-secondary"><i class="bi bi-clock-history"></i> Previously Handled</span>
                                @endif
                            </td>
                            <td class="small text-secondary text-nowrap">
                                <div><span class="text-muted">From:</span> {{ $assignedAt ? $assignedAt->format('d M Y') : '—' }}</div>
                                @if (! $isCurrent && $unassignedAt)
                                    <div><span class="text-muted">Until:</span> {{ $unassignedAt->format('d M Y') }}</div>
                                @endif
                            </td>
                            <td class="text-center text-nowrap">
                                <a href="{{ route('admin.events.orders', $ev) }}" class="badge-soft badge-soft-info text-decoration-none">
                                    {{ number_format((int) $ev->orders_count) }}
                                </a>
                            </td>
                            <td class="text-end fw-semibold text-dark text-nowrap">
                                {{ $currencySymbol }}{{ number_format((float) ($ev->paid_revenue ?? 0), 2) }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center py-5 text-secondary">
                                <i class="bi bi-calendar-x fs-3 d-block mb-2 opacity-50"></i>
                                No stalls or events assigned to this handler yet.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endif
</div>
@endsection
