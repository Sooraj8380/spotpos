@extends('admin.layouts.auth')

@section('title', 'Admin Registration')
@section('heading', 'Create Admin Account')
@section('subheading', 'Register a secured administrator account for SpotPOS')
@section('card-max-width', '500px')

@section('content')
<form method="POST" action="{{ route('admin.register.submit') }}" id="adminRegisterForm" novalidate>
    @csrf

    <div class="mb-3">
        <label for="name" class="form-label fw-medium small">Full Name <span class="text-danger">*</span></label>
        <div class="input-group">
            <span class="input-group-text bg-light border-end-0 text-secondary">
                <i class="bi bi-person"></i>
            </span>
            <input
                type="text"
                id="name"
                name="name"
                value="{{ old('name') }}"
                class="form-control border-start-0 @error('name') is-invalid @enderror"
                placeholder="e.g. Aarav Sharma"
                minlength="2"
                maxlength="50"
                required
                autofocus
                autocomplete="name"
            >
        </div>
        <div id="nameFeedback" class="invalid-feedback @error('name') d-block @enderror">@error('name'){{ $message }}@enderror</div>
    </div>

    <div class="mb-3">
        <label for="email" class="form-label fw-medium small">Email Address <span class="text-danger">*</span></label>
        <div class="input-group">
            <span class="input-group-text bg-light border-end-0 text-secondary">
                <i class="bi bi-envelope"></i>
            </span>
            <input
                type="email"
                id="email"
                name="email"
                value="{{ old('email') }}"
                class="form-control border-start-0 @error('email') is-invalid @enderror"
                placeholder="admin@spotpos.com"
                maxlength="50"
                required
                autocomplete="email"
            >
        </div>
        <div id="emailFeedback" class="invalid-feedback @error('email') d-block @enderror">@error('email'){{ $message }}@enderror</div>
    </div>

    <div class="mb-3">
        <label for="phone" class="form-label fw-medium small">
            Phone Number <span class="text-secondary fw-normal">(Optional)</span>
        </label>
        <div class="input-group">
            <span class="input-group-text bg-light border-end-0 text-secondary">
                <i class="bi bi-telephone"></i>
            </span>
            <input
                type="tel"
                id="phone"
                name="phone"
                value="{{ old('phone') }}"
                class="form-control border-start-0 @error('phone') is-invalid @enderror"
                placeholder="+91 98765 43210"
                minlength="7"
                maxlength="25"
                autocomplete="tel"
            >
        </div>
        <div id="phoneFeedback" class="invalid-feedback @error('phone') d-block @enderror">@error('phone'){{ $message }}@enderror</div>
    </div>

    <div class="mb-3">
        <label for="password" class="form-label fw-medium small">Password <span class="text-danger">*</span></label>
        <div class="input-group">
            <span class="input-group-text bg-light border-end-0 text-secondary">
                <i class="bi bi-shield-lock"></i>
            </span>
            <input
                type="password"
                id="password"
                name="password"
                class="form-control border-start-0 border-end-0 @error('password') is-invalid @enderror"
                placeholder="Minimum 12 characters"
                minlength="12"
                maxlength="50"
                required
                autocomplete="new-password"
            >
            <button type="button" class="input-group-text bg-light border-start-0 text-secondary" id="togglePassword" aria-label="Show password">
                <i class="bi bi-eye" id="togglePasswordIcon"></i>
            </button>
        </div>
        <div id="passwordFeedback" class="invalid-feedback @error('password') d-block @enderror">@error('password'){{ $message }}@enderror</div>

        <div class="mt-2">
            <div class="d-flex justify-content-between align-items-center mb-1">
                <span class="text-secondary" style="font-size: 0.75rem;">Password strength</span>
                <span id="strengthLabel" class="fw-semibold" style="font-size: 0.75rem; color: #64748b;">Not entered</span>
            </div>
            <div class="strength-bar-track">
                <div id="strengthBarFill" class="strength-bar-fill"></div>
            </div>
        </div>

        <div class="password-checklist mt-2" id="registerPasswordChecklist">
            <div class="small fw-semibold text-dark mb-1" style="font-size: 0.76rem;">
                <i class="bi bi-shield-check me-1 text-primary"></i> Admin Password Security Conditions
            </div>
            <div class="row g-1">
                <div class="col-6 password-rule" data-rule="length"><i class="bi bi-circle"></i> 12–50 characters</div>
                <div class="col-6 password-rule" data-rule="uppercase"><i class="bi bi-circle"></i> Uppercase (A-Z)</div>
                <div class="col-6 password-rule" data-rule="lowercase"><i class="bi bi-circle"></i> Lowercase (a-z)</div>
                <div class="col-6 password-rule" data-rule="number"><i class="bi bi-circle"></i> Number (0-9)</div>
                <div class="col-6 password-rule" data-rule="special"><i class="bi bi-circle"></i> Special symbol</div>
                <div class="col-6 password-rule" data-rule="noSpaces"><i class="bi bi-circle"></i> No spaces</div>
                <div class="col-6 password-rule" data-rule="noRepeats"><i class="bi bi-circle"></i> No 3+ same chars</div>
                <div class="col-6 password-rule" data-rule="noWeakOrPersonal"><i class="bi bi-circle"></i> No weak/personal info</div>
            </div>
        </div>
    </div>

    <div class="mb-4">
        <label for="password_confirmation" class="form-label fw-medium small">Confirm Password <span class="text-danger">*</span></label>
        <div class="input-group">
            <span class="input-group-text bg-light border-end-0 text-secondary">
                <i class="bi bi-lock-fill"></i>
            </span>
            <input
                type="password"
                id="password_confirmation"
                name="password_confirmation"
                class="form-control border-start-0 border-end-0 @error('password_confirmation') is-invalid @enderror"
                placeholder="Re-enter your password"
                minlength="12"
                maxlength="50"
                required
                autocomplete="new-password"
            >
            <button type="button" class="input-group-text bg-light border-start-0 text-secondary" id="toggleConfirmPassword" aria-label="Show confirm password">
                <i class="bi bi-eye" id="toggleConfirmPasswordIcon"></i>
            </button>
        </div>
        <div id="confirmFeedback" class="invalid-feedback @error('password_confirmation') d-block @enderror">@error('password_confirmation'){{ $message }}@enderror</div>
    </div>

    <button type="submit" class="btn btn-primary w-100">
        <i class="bi bi-person-plus-fill me-1"></i> Create Admin Account
    </button>

    <div class="text-center mt-3 pt-2 border-top">
        <span class="text-secondary small">Already have an admin account?</span>
        <a href="{{ route('admin.login') }}" class="small fw-semibold text-decoration-none ms-1">Sign in here</a>
    </div>
</form>
@endsection

@push('scripts')
@include('admin.auth._password_policy')
<script>
(function () {
    const validator = window.AdminAuthValidator;
    validator.bindPasswordToggle('togglePassword', 'password', 'togglePasswordIcon');
    validator.bindPasswordToggle('toggleConfirmPassword', 'password_confirmation', 'toggleConfirmPasswordIcon');

    const form = document.getElementById('adminRegisterForm');
    const nameInput = document.getElementById('name');
    const emailInput = document.getElementById('email');
    const phoneInput = document.getElementById('phone');
    const passwordInput = document.getElementById('password');
    const confirmInput = document.getElementById('password_confirmation');

    const nameFeedback = document.getElementById('nameFeedback');
    const emailFeedback = document.getElementById('emailFeedback');
    const phoneFeedback = document.getElementById('phoneFeedback');
    const passwordFeedback = document.getElementById('passwordFeedback');
    const confirmFeedback = document.getElementById('confirmFeedback');

    const checklist = document.getElementById('registerPasswordChecklist');
    const strengthFill = document.getElementById('strengthBarFill');
    const strengthLabel = document.getElementById('strengthLabel');

    function checkName(touched = true) {
        return validator.setFieldState(nameInput, nameFeedback, validator.validateName(nameInput.value), touched);
    }

    function checkEmail(touched = true) {
        return validator.setFieldState(emailInput, emailFeedback, validator.validateEmail(emailInput.value), touched);
    }

    function checkPhone(touched = true) {
        return validator.setFieldState(phoneInput, phoneFeedback, validator.validatePhone(phoneInput.value), touched);
    }

    function updateStrengthMeter(result, hasInput) {
        if (!hasInput) {
            strengthFill.style.width = '0%';
            strengthFill.style.backgroundColor = '#e2e8f0';
            strengthLabel.textContent = 'Not entered';
            strengthLabel.style.color = '#64748b';
            return;
        }

        const pct = Math.round((result.passedCount / result.totalCount) * 100);
        strengthFill.style.width = pct + '%';

        if (result.valid) {
            strengthFill.style.backgroundColor = '#16a34a';
            strengthLabel.textContent = 'High Security';
            strengthLabel.style.color = '#15803d';
        } else if (result.passedCount >= 6) {
            strengthFill.style.backgroundColor = '#eab308';
            strengthLabel.textContent = 'Almost There';
            strengthLabel.style.color = '#a16207';
        } else if (result.passedCount >= 4) {
            strengthFill.style.backgroundColor = '#f97316';
            strengthLabel.textContent = 'Fair';
            strengthLabel.style.color = '#c2410c';
        } else {
            strengthFill.style.backgroundColor = '#dc2626';
            strengthLabel.textContent = 'Weak';
            strengthLabel.style.color = '#b91c1c';
        }
    }

    function checkPassword(touched = true) {
        const val = passwordInput.value;
        const result = validator.evaluatePassword(val, {
            name: nameInput.value,
            email: emailInput.value,
        });

        validator.updateChecklist(checklist, result.checks, val.length > 0);
        updateStrengthMeter(result, val.length > 0);

        return validator.setFieldState(passwordInput, passwordFeedback, result.firstError, touched);
    }

    function checkConfirm(touched = true) {
        const val = confirmInput.value;
        let error = '';
        if (!val) {
            error = 'Please confirm your password.';
        } else if (val !== passwordInput.value) {
            error = 'Password confirmation does not match.';
        }
        return validator.setFieldState(confirmInput, confirmFeedback, error, touched);
    }

    nameInput.addEventListener('input', function () {
        checkName(true);
        if (passwordInput.value) checkPassword(true);
    });
    emailInput.addEventListener('input', function () {
        checkEmail(true);
        if (passwordInput.value) checkPassword(true);
    });
    phoneInput.addEventListener('input', function () {
        checkPhone(true);
    });
    passwordInput.addEventListener('input', function () {
        checkPassword(true);
        if (confirmInput.value) checkConfirm(true);
    });
    confirmInput.addEventListener('input', function () {
        checkConfirm(true);
    });

    form.addEventListener('submit', function (event) {
        const okName = checkName(true);
        const okEmail = checkEmail(true);
        const okPhone = checkPhone(true);
        const okPassword = checkPassword(true);
        const okConfirm = checkConfirm(true);

        if (!okName || !okEmail || !okPhone || !okPassword || !okConfirm) {
            event.preventDefault();
            event.stopPropagation();
            const firstInvalid = form.querySelector('.is-invalid');
            if (firstInvalid) firstInvalid.focus();
        }
    });
})();
</script>
@endpush
