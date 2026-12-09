@extends('admin.layouts.app')

@section('title', 'Add Stall Handler / User')
@section('page-title', 'Create Stall Handler / Admin User')
@section('page-subtitle', 'Create a stall handler or administrator account')

@section('content')
<div class="mb-2">
    <a href="{{ route('admin.users.index') }}" class="btn btn-sm btn-light border">
        <i class="bi bi-arrow-left me-1"></i> Back to Stall Handlers
    </a>
</div>

<form method="POST" action="{{ route('admin.users.store') }}">
    @csrf
    <div class="saas-card">
        <div class="saas-card-header">
            <h3 class="h6 fw-bold mb-0">Account Details</h3>
        </div>
        <div class="saas-card-body">
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label small fw-medium">Full Name <span class="text-danger">*</span></label>
                    <input type="text" name="name" maxlength="50" value="{{ old('name') }}" class="form-control @error('name') is-invalid @enderror" required>
                    @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-medium">Email Address <span class="text-danger">*</span></label>
                    <input type="email" name="email" maxlength="50" value="{{ old('email') }}" class="form-control @error('email') is-invalid @enderror" required>
                    @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-medium">Phone Number</label>
                    <input type="text" name="phone" maxlength="25" value="{{ old('phone') }}" class="form-control @error('phone') is-invalid @enderror" placeholder="+91 9876543210">
                    @error('phone')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-medium">Role <span class="text-danger">*</span></label>
                    <select name="role" id="userRoleSelect" class="form-select @error('role') is-invalid @enderror" required>
                        @foreach (\App\Models\User::ADMIN_ROLES as $k => $label)
                            <option value="{{ $k }}" {{ old('role', \App\Models\User::ROLE_STAFF) === $k ? 'selected' : '' }}>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('role')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-4 d-flex align-items-end pb-1">
                    <input type="hidden" name="is_active" value="0">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" id="is_active" name="is_active" value="1" {{ old('is_active', true) ? 'checked' : '' }}>
                        <label class="form-check-label small fw-medium" for="is_active">Account Active</label>
                    </div>
                </div>

                <div class="col-md-6">
                    <label for="user_password" class="form-label small fw-medium">Password <span class="text-danger">*</span></label>
                    <div class="input-group">
                        <input type="password" id="user_password" name="password" class="form-control @error('password') is-invalid @enderror" required>
                        <button type="button" class="btn btn-outline-secondary" data-password-toggle="#user_password" aria-label="Show password" title="Show password">
                            <i class="bi bi-eye"></i>
                        </button>
                    </div>
                    <div class="form-text">Min {{ $passwordPolicy['minLength'] }} chars, uppercase, lowercase, number, and special character.</div>
                    @error('password')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <label for="user_password_confirmation" class="form-label small fw-medium">Confirm Password <span class="text-danger">*</span></label>
                    <div class="input-group">
                        <input type="password" id="user_password_confirmation" name="password_confirmation" class="form-control" required>
                        <button type="button" class="btn btn-outline-secondary" data-password-toggle="#user_password_confirmation" aria-label="Show password" title="Show password">
                            <i class="bi bi-eye"></i>
                        </button>
                    </div>
                </div>
            </div>
        </div>
        <div class="saas-card-body border-top d-flex justify-content-end gap-2 bg-light bg-opacity-50">
            <a href="{{ route('admin.users.index') }}" class="btn btn-outline-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary px-4">Create User</button>
        </div>
    </div>
</form>
@endsection
