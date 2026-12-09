@extends('admin.layouts.app')

@section('title', $user->name . ' — Stall Handler Details')
@section('page-title', $user->name)
@section('page-subtitle', ($user->isSuperAdmin() ? (\App\Models\User::ADMIN_ROLES[$user->role] ?? 'Administrator') : 'Stall Handler') . ' • ' . $user->email)

@section('content')
<div class="mb-2">
    <a href="{{ route('admin.users.index') }}" class="btn btn-sm btn-light border">
        <i class="bi bi-arrow-left me-1"></i> Back to Stall Handlers
    </a>
</div>

<div class="saas-card overflow-hidden">
    <!-- Card Header: Identity & Status -->
    <div class="saas-card-header flex-wrap gap-2">
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <span class="rounded-circle bg-primary text-white d-inline-flex align-items-center justify-content-center fw-bold" style="width: 34px; height: 34px; font-size: 0.85rem;">
                {{ strtoupper(substr($user->name, 0, 1)) }}
            </span>
            <div>
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <h3 class="h6 fw-bold mb-0">{{ $user->name }}</h3>
                    @if ($user->isSuperAdmin())
                        <span class="badge-soft badge-soft-purple">{{ \App\Models\User::ADMIN_ROLES[$user->role] ?? ucfirst($user->role) }}</span>
                    @else
                        <span class="badge-soft badge-soft-primary">Stall Handler</span>
                    @endif
                    @if ($user->isLockedOut())
                        <span class="badge-soft badge-soft-danger">Locked</span>
                    @elseif ($user->is_active)
                        <span class="badge-soft badge-soft-success">Active</span>
                    @else
                        <span class="badge-soft badge-soft-secondary">Inactive</span>
                    @endif
                </div>
            </div>
        </div>
        <div class="d-flex gap-2">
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

    <!-- Account Info & Compact Summary Strip -->
    <div class="saas-card-body bg-light bg-opacity-50">
        <div class="row g-3 align-items-center">
            <div class="col-6 col-md-3">
                <div class="text-secondary" style="font-size: 0.74rem;">Email</div>
                <div class="small fw-medium text-truncate">{{ $user->email }}</div>
            </div>
            <div class="col-6 col-md-2">
                <div class="text-secondary" style="font-size: 0.74rem;">Phone</div>
                <div class="small fw-medium font-monospace">{{ $user->phone ?: '—' }}</div>
            </div>
            <div class="col-6 col-md-3">
                <div class="text-secondary" style="font-size: 0.74rem;">Last Login</div>
                <div class="small fw-medium">{{ $user->last_login_at ? $user->last_login_at->format('d M Y, h:i A') : 'Never' }}</div>
            </div>
            <div class="col-6 col-md-4">
                <div class="d-flex flex-wrap gap-3 justify-content-md-end">
                    <div>
                        <div class="text-secondary" style="font-size: 0.72rem;">Total Stalls</div>
                        <div class="fw-bold">{{ $user->isSuperAdmin() ? 'All' : number_format($handledEvents->count()) }}</div>
                    </div>
                    <div>
                        <div class="text-secondary" style="font-size: 0.72rem;">Active</div>
                        <div class="fw-bold text-primary">{{ $user->isSuperAdmin() ? 'Global' : number_format($activeCount) }}</div>
                    </div>
                    <div>
                        <div class="text-secondary" style="font-size: 0.72rem;">Previous</div>
                        <div class="fw-bold text-secondary">{{ $user->isSuperAdmin() ? '—' : number_format($pastCount) }}</div>
                    </div>
                    <div>
                        <div class="text-secondary" style="font-size: 0.72rem;">Printed</div>
                        <div class="fw-bold text-success">{{ number_format($printedCountsByEvent->sum()) }}</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <hr class="my-0" style="border-top: 2px solid var(--border-color); opacity: 1;">

    <!-- Handled Stalls / Events History Table -->
    <div class="saas-card-body">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h4 class="h6 fw-bold mb-0">Stalls / Events Handled</h4>
            <span class="small text-secondary">{{ $handledEvents->count() }} record(s)</span>
        </div>

        @if ($user->isSuperAdmin() && $handledEvents->isEmpty())
            <div class="border rounded-3 text-center py-5 px-3 text-secondary bg-light bg-opacity-50">
                <i class="bi bi-shield-check fs-2 d-block mb-2 opacity-50"></i>
                This user has global Super Admin / Operations Manager access across all events and stalls.
            </div>
        @else
            <div class="border rounded-3 overflow-hidden bg-white">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Event / Stall</th>
                                <th>City / Place</th>
                                <th>Assignment</th>
                                <th>Assigned Period</th>
                                <th class="text-center">Orders</th>
                                <th class="text-end">Paid Revenue</th>
                                <th class="text-center">Printed</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($handledEvents as $ev)
                                @php($isCurrent = (bool) ($ev->pivot->is_active ?? false))
                                @php($assignedAt = $ev->pivot->assigned_at ? \Carbon\Carbon::parse($ev->pivot->assigned_at) : null)
                                @php($unassignedAt = $ev->pivot->unassigned_at ? \Carbon\Carbon::parse($ev->pivot->unassigned_at) : null)
                                <tr>
                                    <td>
                                        <a href="{{ route('admin.events.show', $ev) }}" class="fw-semibold text-decoration-none">
                                            {{ $ev->name }}
                                        </a>
                                        <div class="small mt-1">
                                            <span class="badge-soft badge-soft-primary">{{ $ev->code }}</span>
                                            @if (! $ev->is_active)
                                                <span class="badge-soft badge-soft-secondary ms-1">Event Ended</span>
                                            @endif
                                        </div>
                                    </td>
                                    <td class="small">{{ $ev->place }}</td>
                                    <td>
                                        @if ($isCurrent)
                                            <span class="badge-soft badge-soft-success"><i class="bi bi-check-circle-fill"></i> Currently Assigned</span>
                                        @else
                                            <span class="badge-soft badge-soft-secondary"><i class="bi bi-clock-history"></i> Previously Handled</span>
                                        @endif
                                    </td>
                                    <td class="small text-secondary">
                                        <div>From: {{ $assignedAt ? $assignedAt->format('d M Y, h:i A') : '—' }}</div>
                                        @if (! $isCurrent && $unassignedAt)
                                            <div>Until: {{ $unassignedAt->format('d M Y, h:i A') }}</div>
                                        @endif
                                    </td>
                                    <td class="text-center">
                                        <a href="{{ route('admin.events.orders', $ev) }}" class="badge-soft badge-soft-info text-decoration-none">
                                            {{ number_format((int) $ev->orders_count) }}
                                        </a>
                                    </td>
                                    <td class="text-end fw-semibold">
                                        {{ $currencySymbol }}{{ number_format((float) ($ev->paid_revenue ?? 0), 2) }}
                                    </td>
                                    <td class="text-center small">
                                        {{ number_format((int) ($printedCountsByEvent->get($ev->id, 0))) }}
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="text-center py-5 text-secondary">
                                        No stalls or events assigned to this handler yet.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    </div>
</div>
@endsection
