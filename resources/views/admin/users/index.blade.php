@extends('admin.layouts.app')

@section('title', 'Stall Handlers & Users')
@section('page-title', 'Stall Handlers & Admin Users')
@section('page-subtitle', 'Assign stall handlers to specific city events; reassign them anytime as events move')

@section('content')
<div class="saas-card">
    <div class="saas-card-header flex-wrap gap-3">
        <div class="d-flex justify-content-between align-items-center w-100">
            <h3 class="h6 fw-bold mb-0">Users &amp; Stall Handlers</h3>
            <a href="{{ route('admin.users.create') }}" class="btn btn-sm btn-primary">
                <i class="bi bi-person-plus-fill me-1"></i> Add Stall Handler / User
            </a>
        </div>
        <form method="GET" action="{{ route('admin.users.index') }}" class="row g-2 align-items-end w-100">
            <div class="col-md-3">
                <label class="form-label small fw-medium mb-1">Search</label>
                <input type="text" name="search" value="{{ $search }}" class="form-control form-control-sm" placeholder="Name, email, phone...">
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label small fw-medium mb-1">Assigned Event / City</label>
                <select name="event_id" class="form-select form-select-sm" data-searchable-select data-search-placeholder="Search events...">
                    <option value="" data-search-text="all events">All Events</option>
                    @foreach ($events as $ev)
                        <option value="{{ $ev->id }}" data-search-text="{{ $ev->name }} {{ $ev->place }} {{ $ev->code ?? '' }}" {{ $eventId === (string) $ev->id ? 'selected' : '' }}>
                            {{ $ev->name }} ({{ $ev->place }}) {{ $ev->is_active ? '' : '[Ended]' }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-medium mb-1">Role</label>
                <select name="role" class="form-select form-select-sm">
                    <option value="">All Roles</option>
                    @foreach (\App\Models\User::ADMIN_ROLES as $k => $label)
                        <option value="{{ $k }}" {{ $role === $k ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-medium mb-1">Status</label>
                <select name="status" class="form-select form-select-sm">
                    <option value="">All Statuses</option>
                    <option value="active" {{ $status === 'active' ? 'selected' : '' }}>Active</option>
                    <option value="inactive" {{ $status === 'inactive' ? 'selected' : '' }}>Inactive</option>
                </select>
            </div>
            <div class="col-6 col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-primary flex-fill">Filter</button>
                <a href="{{ route('admin.users.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>

    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead>
                <tr>
                    <th>Name</th>
                    <th>Role</th>
                    <th>Assigned Event(s) / City</th>
                    <th>Phone</th>
                    <th>Status</th>
                    <th>Last Login</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($users as $u)
                    <tr>
                        <td>
                            <a href="{{ route('admin.users.show', $u) }}" class="fw-semibold text-decoration-none text-dark">{{ $u->name }}</a>
                            <div class="small text-secondary">{{ $u->email }}</div>
                        </td>
                        <td>
                            @if ($u->isSuperAdmin())
                                <span class="badge-soft badge-soft-purple">{{ \App\Models\User::ADMIN_ROLES[$u->role] ?? ucfirst($u->role) }}</span>
                            @else
                                <span class="badge-soft badge-soft-primary">Stall Handler</span>
                            @endif
                        </td>
                        <td>
                            @if ($u->isSuperAdmin())
                                <span class="text-secondary small">All Events (Global Access)</span>
                            @else
                                @php($activeAssignments = $u->events->filter(fn ($e) => (bool) ($e->pivot->is_active ?? false)))
                                @php($pastAssignmentsCount = $u->events->count() - $activeAssignments->count())
                                @if ($activeAssignments->isEmpty())
                                    <span class="badge-soft badge-soft-warning">No Event Assigned</span>
                                @else
                                    <div class="d-flex flex-wrap gap-1">
                                        @foreach ($activeAssignments as $ev)
                                            <span class="badge-soft {{ $ev->is_active ? 'badge-soft-info' : 'badge-soft-secondary' }}">
                                                {{ $ev->name }} ({{ $ev->place }}){{ $ev->is_active ? '' : ' • Ended' }}
                                            </span>
                                        @endforeach
                                    </div>
                                @endif
                                @if ($pastAssignmentsCount > 0)
                                    <div class="mt-1">
                                        <a href="{{ route('admin.users.show', $u) }}" class="text-secondary text-decoration-none" style="font-size: 0.73rem;">
                                            <i class="bi bi-clock-history me-1"></i>{{ $pastAssignmentsCount }} previously handled
                                        </a>
                                    </div>
                                @endif
                            @endif
                        </td>
                        <td class="small font-monospace">{{ $u->phone ?? '—' }}</td>
                        <td>
                            @if ($u->isLockedOut())
                                <span class="badge-soft badge-soft-danger">Locked</span>
                            @elseif ($u->is_active)
                                <span class="badge-soft badge-soft-success">Active</span>
                            @else
                                <span class="badge-soft badge-soft-secondary">Inactive</span>
                            @endif
                        </td>
                        <td class="small text-secondary">{{ $u->last_login_at ? $u->last_login_at->format('d M Y, h:i A') : 'Never' }}</td>
                        <td class="text-end text-nowrap">
                            @if ($u->isLockedOut())
                                <form method="POST" action="{{ route('admin.users.unlock', $u) }}" class="d-inline">
                                    @csrf
                                    <button type="submit" class="btn btn-sm btn-outline-warning" title="Unlock Account">
                                        <i class="bi bi-unlock"></i>
                                    </button>
                                </form>
                            @endif
                            @if ((int) $u->id !== (int) auth()->id() && $u->role !== \App\Models\User::ROLE_ADMIN)
                                <form
                                    method="POST"
                                    action="{{ route('admin.users.toggle-active', $u) }}"
                                    class="d-inline"
                                    data-confirm="{{ $u->is_active ? "Deactivate '{$u->name}'? They will not be able to log in until reactivated." : "Activate '{$u->name}'? They will be able to log in again." }}"
                                    data-confirm-title="{{ $u->is_active ? 'Deactivate User' : 'Activate User' }}"
                                    data-confirm-btn="{{ $u->is_active ? 'Deactivate' : 'Activate' }}"
                                    data-confirm-btn-class="{{ $u->is_active ? 'btn-warning' : 'btn-success' }}"
                                >
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="btn btn-sm btn-outline-secondary" title="{{ $u->is_active ? 'Deactivate' : 'Activate' }}">
                                        <i class="bi {{ $u->is_active ? 'bi-pause-circle' : 'bi-play-circle' }}"></i>
                                    </button>
                                </form>
                            @endif
                            <a href="{{ route('admin.users.show', $u) }}" class="btn btn-sm btn-outline-secondary" title="View Details">
                                <i class="bi bi-eye"></i>
                            </a>
                            <a href="{{ route('admin.users.edit', $u) }}" class="btn btn-sm btn-outline-primary" title="Edit User">
                                <i class="bi bi-pencil "></i> 
                            </a>
                            @if ($u->role === \App\Models\User::ROLE_STAFF)
                                <a href="{{ route('admin.users.assign', $u) }}" class="btn btn-sm btn-primary" title="Assign Stall / Event">
                                    <i class="bi bi-geo-alt "></i> 
                                </a>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="text-center py-5 text-secondary">No users found.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($users->hasPages())
        <div class="saas-card-body border-top py-3">
            {{ $users->links() }}
        </div>
    @endif
</div>
@endsection
