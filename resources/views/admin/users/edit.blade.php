@extends('admin.layouts.app')

@section('title', 'Edit User')
@section('page-title', 'Edit User Details')
@section('page-subtitle', $user->name . ' (' . $user->email . ')')

@section('content')
@php($fromShow = request()->query('redirect') === 'show')
<div class="mb-2 d-flex justify-content-between align-items-center gap-2 flex-wrap">
    <a href="{{ $fromShow ? route('admin.users.show', $user) : route('admin.users.index') }}" class="btn btn-sm btn-light border">
        <i class="bi bi-arrow-left me-1"></i> Back
    </a>
    <div class="d-flex gap-2">
        <a href="{{ route('admin.users.show', $user) }}" class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-eye me-1"></i> View Details
        </a>
        @if ($user->role === \App\Models\User::ROLE_STAFF)
            <a href="{{ route('admin.users.assign', $user) }}" class="btn btn-sm btn-outline-primary">
                <i class="bi bi-geo-alt me-1"></i> Assign Events
            </a>
        @endif
    </div>
</div>

<form method="POST" action="{{ route('admin.users.update', $user) }}">
    @csrf
    @method('PUT')
    @if ($fromShow)
        <input type="hidden" name="_redirect_to" value="show">
    @endif
    <div class="saas-card">
        <div class="saas-card-header">
            <h3 class="h6 fw-bold mb-0">Account Details</h3>
        </div>
        <div class="saas-card-body">
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label small fw-medium">Full Name <span class="text-danger">*</span></label>
                    <input type="text" name="name" maxlength="50" value="{{ old('name', $user->name) }}" class="form-control @error('name') is-invalid @enderror" required>
                    @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-medium">Email Address <span class="text-danger">*</span></label>
                    <input type="email" name="email" maxlength="50" value="{{ old('email', $user->email) }}" class="form-control @error('email') is-invalid @enderror" required>
                    @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-medium">Phone Number</label>
                    <input type="text" name="phone" maxlength="25" value="{{ old('phone', $user->phone) }}" class="form-control @error('phone') is-invalid @enderror">
                    @error('phone')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-medium">Role <span class="text-danger">*</span></label>
                    <select name="role" id="userRoleSelect" class="form-select @error('role') is-invalid @enderror" required>
                        @foreach (\App\Models\User::ADMIN_ROLES as $k => $label)
                            <option value="{{ $k }}" {{ old('role', $user->role) === $k ? 'selected' : '' }}>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('role')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-4 d-flex align-items-end pb-1">
                    <input type="hidden" name="is_active" value="0">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" id="is_active" name="is_active" value="1" {{ old('is_active', $user->is_active) ? 'checked' : '' }}>
                        <label class="form-check-label small fw-medium" for="is_active">Account Active</label>
                    </div>
                </div>

                <div class="col-md-6">
                    <label for="user_password" class="form-label small fw-medium">New Password (optional)</label>
                    <div class="input-group">
                        <input type="password" id="user_password" name="password" class="form-control @error('password') is-invalid @enderror" placeholder="Leave blank to keep current password">
                        <button type="button" class="btn btn-outline-secondary" data-password-toggle="#user_password" aria-label="Show password" title="Show password">
                            <i class="bi bi-eye"></i>
                        </button>
                    </div>
                    <div class="form-text">If changing: min {{ $passwordPolicy['minLength'] }} chars, upper/lowercase, number, special char.</div>
                    @error('password')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <label for="user_password_confirmation" class="form-label small fw-medium">Confirm New Password</label>
                    <div class="input-group">
                        <input type="password" id="user_password_confirmation" name="password_confirmation" class="form-control">
                        <button type="button" class="btn btn-outline-secondary" data-password-toggle="#user_password_confirmation" aria-label="Show password" title="Show password">
                            <i class="bi bi-eye"></i>
                        </button>
                    </div>
                </div>
            </div>
        </div>
        <div class="saas-card-body border-top d-flex justify-content-end gap-2 bg-light bg-opacity-50">
            <a href="{{ $fromShow ? route('admin.users.show', $user) : route('admin.users.index') }}" class="btn btn-outline-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary px-4">Save Changes</button>
        </div>
    </div>
</form>
@endsection
