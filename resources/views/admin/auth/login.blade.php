@extends('admin.layouts.auth')

@section('title', 'Admin Login')
@section('body-class', 'login-page')

@push('styles')
<style>
    body.login-page {
        background: #ffffff;
        margin: 0;
        padding: 0;
        display: block;
        min-height: 100vh;
    }

    .login-split {
        min-height: 100vh;
        display: grid;
        grid-template-columns: 1.08fr 0.92fr;
    }

    /* Left Visual Panel — Dark Showcase Canvas */
    .login-visual {
        position: relative;
        background: radial-gradient(circle at 50% 48%, #101216 0%, #07080b 60%, #030406 100%);
        padding: 2.5rem 3rem;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        overflow: hidden;
    }

    .visual-header {
        display: flex;
        align-items: center;
        gap: 0.75rem;
        z-index: 2;
    }

    .visual-logo {
        width: 44px;
        height: 44px;
        border-radius: 11px;
        background: rgba(255, 255, 255, 0.96);
        border: 1px solid rgba(255, 255, 255, 0.22);
        padding: 3px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        overflow: hidden;
        flex-shrink: 0;
        box-shadow: 0 8px 18px -6px rgba(0, 0, 0, 0.55);
    }

    .visual-logo img {
        width: 100%;
        height: 100%;
        object-fit: contain;
        display: block;
    }

    .visual-brand-name {
        font-size: 1.02rem;
        font-weight: 700;
        color: #f8fafc;
        letter-spacing: -0.015em;
        line-height: 1.2;
    }

    .visual-brand-sub {
        font-size: 0.74rem;
        font-weight: 500;
        color: #94a3b8;
    }

    .visual-stage {
        position: relative;
        flex: 1;
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 1.25rem 0;
        z-index: 1;
    }

    .visual-art-wrap {
        position: relative;
        width: 100%;
        max-width: 480px;
        display: flex;
        align-items: center;
        justify-content: center;
        animation: artFadeIn 0.6s cubic-bezier(0.16, 1, 0.3, 1) both;
    }

    .visual-art-wrap::after {
        display: none;
    }

    .visual-art {
        position: relative;
        z-index: 1;
        display: block;
        width: 100%;
        height: auto;
        aspect-ratio: 1 / 1;
        object-fit: contain;
        /* Feather all four edges seamlessly into the dark canvas background */
        -webkit-mask-image:
            linear-gradient(to right, transparent 0%, rgba(0, 0, 0, 0.55) 7%, #000 16%, #000 84%, rgba(0, 0, 0, 0.55) 93%, transparent 100%),
            linear-gradient(to bottom, transparent 0%, rgba(0, 0, 0, 0.55) 7%, #000 16%, #000 84%, rgba(0, 0, 0, 0.55) 93%, transparent 100%);
        -webkit-mask-composite: source-in;
        mask-image:
            linear-gradient(to right, transparent 0%, rgba(0, 0, 0, 0.55) 7%, #000 16%, #000 84%, rgba(0, 0, 0, 0.55) 93%, transparent 100%),
            linear-gradient(to bottom, transparent 0%, rgba(0, 0, 0, 0.55) 7%, #000 16%, #000 84%, rgba(0, 0, 0, 0.55) 93%, transparent 100%);
        mask-composite: intersect;
        transition: transform 0.6s cubic-bezier(0.16, 1, 0.3, 1);
    }

    .visual-stage:hover .visual-art {
        transform: translateY(-4px) scale(1.015);
    }

    .visual-footer {
        max-width: 420px;
        z-index: 2;
    }

    .visual-headline {
        font-size: 1.35rem;
        font-weight: 700;
        color: #f8fafc;
        letter-spacing: -0.025em;
        line-height: 1.3;
        margin-bottom: 0.35rem;
    }

    .visual-copy {
        font-size: 0.88rem;
        color: #cbd5e1;
        line-height: 1.5;
        margin: 0;
    }

    /* Right Form Column */
    .login-main {
        background:
            radial-gradient(circle at 88% 14%, rgba(99, 102, 241, 0.15) 0%, transparent 46%),
            radial-gradient(circle at 10% 88%, rgba(16, 185, 129, 0.08) 0%, transparent 50%),
            linear-gradient(155deg, #ffffff 0%, #f8fafc 46%, #eef2ff 100%);
        display: flex;
        flex-direction: column;
        justify-content: center;
        align-items: center;
        padding: 3rem 2.25rem;
        position: relative;
        overflow: hidden;
    }

    .login-box {
        width: 100%;
        max-width: 425px;
        background: rgba(255, 255, 255, 0.86);
        backdrop-filter: blur(16px);
        -webkit-backdrop-filter: blur(16px);
        border: 1px solid rgba(255, 255, 255, 0.95);
        border-radius: 22px;
        padding: 2.35rem 2.15rem;
        box-shadow:
            0 24px 50px -18px rgba(15, 23, 42, 0.12),
            0 6px 18px -6px rgba(79, 70, 229, 0.08);
        animation: formFadeIn 0.45s ease-out both;
    }

    .login-brand-logo {
        display: flex;
        justify-content: center;
        margin-bottom: 1rem;
    }

    .login-brand-logo img {
        width: 96px;
        height: 96px;
        object-fit: contain;
        display: block;
    }

    .login-title {
        font-size: 1.75rem;
        font-weight: 700;
        letter-spacing: -0.03em;
        color: #0f172a;
        margin-bottom: 0.4rem;
    }

    .login-subtitle {
        font-size: 0.92rem;
        color: #64748b;
        margin-bottom: 2rem;
    }

    .field-label {
        display: flex;
        align-items: center;
        justify-content: space-between;
        font-size: 0.83rem;
        font-weight: 600;
        color: #334155;
        margin-bottom: 0.45rem;
    }

    .caps-hint {
        display: none;
        align-items: center;
        gap: 0.25rem;
        font-size: 0.74rem;
        font-weight: 600;
        color: #b45309;
    }

    .caps-hint.is-visible {
        display: inline-flex;
    }

    .input-shell {
        position: relative;
        display: flex;
        align-items: center;
        border: 1.5px solid #e2e8f0;
        border-radius: 12px;
        background: #f8fafc;
        transition: border-color 0.16s ease, box-shadow 0.16s ease, background-color 0.16s ease;
    }

    .input-shell:hover {
        border-color: #cbd5e1;
    }

    .input-shell:focus-within {
        border-color: #4f46e5;
        background: #ffffff;
        box-shadow: 0 0 0 4px rgba(79, 70, 229, 0.12);
    }

    .input-shell:has(.form-control.is-invalid) {
        border-color: #dc2626;
        background: #fffafa;
    }

    .input-shell:has(.form-control.is-invalid):focus-within {
        box-shadow: 0 0 0 4px rgba(220, 38, 38, 0.12);
    }

    .input-shell:has(.form-control.is-valid) {
        border-color: #16a34a;
        background: #ffffff;
    }

    .input-shell-icon {
        padding-left: 0.95rem;
        color: #94a3b8;
        font-size: 1rem;
        display: inline-flex;
        align-items: center;
        pointer-events: none;
        transition: color 0.16s ease;
    }

    .input-shell:focus-within .input-shell-icon {
        color: #4f46e5;
    }

    .input-shell .form-control {
        border: none !important;
        background: transparent !important;
        box-shadow: none !important;
        background-image: none !important;
        padding: 0.78rem 0.85rem 0.78rem 0.65rem;
        font-size: 0.94rem;
        color: #0f172a;
        width: 100%;
    }

    .input-shell .form-control::placeholder {
        color: #94a3b8;
    }

    .input-shell-action {
        border: none;
        background: transparent;
        padding: 0 0.95rem;
        color: #94a3b8;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        height: 100%;
        transition: color 0.15s ease;
    }

    .input-shell-action:hover {
        color: #0f172a;
    }

    .remember-check .form-check-input {
        width: 1.05em;
        height: 1.05em;
        border-color: #cbd5e1;
        cursor: pointer;
    }

    .remember-check .form-check-input:checked {
        background-color: #4f46e5;
        border-color: #4f46e5;
    }

    .remember-check .form-check-input:focus {
        box-shadow: 0 0 0 0.2rem rgba(79, 70, 229, 0.18);
    }

    .btn-signin {
        width: 100%;
        border: none;
        border-radius: 12px !important;
        padding: 0.85rem 1.25rem;
        background: linear-gradient(135deg, #4f46e5 0%, #6366f1 100%);
        color: #ffffff;
        font-weight: 600;
        font-size: 0.95rem;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 0.5rem;
        box-shadow: 0 10px 24px -10px rgba(79, 70, 229, 0.7);
        transition: background 0.16s ease, transform 0.16s ease, box-shadow 0.16s ease;
    }

    .btn-signin:hover,
    .btn-signin:focus {
        background: linear-gradient(135deg, #4338ca 0%, #4f46e5 100%);
        color: #ffffff;
        transform: translateY(-1px);
        box-shadow: 0 14px 28px -10px rgba(79, 70, 229, 0.78);
    }

    .btn-signin:active {
        transform: translateY(0);
    }

    .btn-signin:disabled {
        opacity: 0.8;
        transform: none;
        cursor: not-allowed;
    }

    .login-alert {
        border-radius: 12px;
        font-size: 0.85rem;
        padding: 0.75rem 0.95rem;
        margin-bottom: 1.35rem;
        border-width: 1px;
    }

    .login-meta {
        margin-top: 2rem;
        text-align: center;
        font-size: 0.76rem;
        color: #94a3b8;
    }

    @keyframes artFadeIn {
        from { opacity: 0; transform: translateY(10px) scale(0.98); }
        to { opacity: 1; transform: translateY(0) scale(1); }
    }

    @keyframes formFadeIn {
        from { opacity: 0; transform: translateY(8px); }
        to { opacity: 1; transform: translateY(0); }
    }

    @media (max-width: 991.98px) {
        .login-split {
            grid-template-columns: 1fr;
            grid-template-rows: auto 1fr;
        }

        .login-visual {
            padding: 1.35rem 1.5rem 1.25rem;
            align-items: center;
            text-align: center;
        }

        .visual-header {
            width: 100%;
            justify-content: center;
        }

        .visual-stage {
            padding: 0.65rem 0 0.25rem;
        }

        .visual-art-wrap {
            max-width: 230px;
        }

        .visual-footer {
            display: none;
        }

        .login-main {
            padding: 1.5rem 1.15rem 2.25rem;
            justify-content: flex-start;
        }

        .login-box {
            padding: 1.75rem 1.35rem;
            border-radius: 18px;
        }

        .login-brand-logo img {
            width: 76px;
            height: 76px;
        }

        .login-subtitle {
            margin-bottom: 1.5rem;
        }
    }
</style>
@endpush

@section('auth-shell')
<div class="login-split">
    <!-- Left Seamless Illustration Showcase -->
    <section class="login-visual" aria-label="Brand showcase">
        <div class="visual-header">
            <span class="visual-logo">
                <img
                    src="{{ asset('img/crocodile_logo.png') }}"
                    alt="{{ $appShopName ?? 'SpotPOS' }} Logo"
                >
            </span>
            <div>
                <div class="visual-brand-name">{{ $appShopName ?? 'SpotPOS Admin' }}</div>
                <div class="visual-brand-sub">QR Ordering &amp; POS Console</div>
            </div>
        </div>

        <div class="visual-stage">
            <div class="visual-art-wrap">
                <img
                    src="{{ asset('img/' . rawurlencode('WHY CROCODILE.png')) }}"
                    alt="{{ $appShopName ?? 'SpotPOS' }} Crocodile drinks showcase"
                    class="visual-art"
                >
            </div>
        </div>

        <div class="visual-footer">
            <h2 class="visual-headline">Built for fast-moving food counters.</h2>
            <p class="visual-copy">
                Manage menus, live QR orders, kitchen tokens, and daily sales from one focused workspace.
            </p>
        </div>
    </section>

    <!-- Right Sign-In Column -->
    <main class="login-main">
        <div class="login-box">
            <div class="login-brand-logo">
                <img
                    src="{{ asset('img/crocodile_logo.png') }}"
                    alt="{{ $appShopName ?? 'SpotPOS' }} Logo"
                >
            </div>
            <h1 class="login-title">Welcome back</h1>
            <p class="login-subtitle">Sign in to access Admin Panel</p>

            @if (session('success'))
                <div class="alert alert-success alert-dismissible fade show login-alert" role="alert">
                    <i class="bi bi-check-circle-fill me-1"></i> {{ session('success') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            @endif

            @if (session('status'))
                <div class="alert alert-info alert-dismissible fade show login-alert" role="alert">
                    <i class="bi bi-info-circle-fill me-1"></i> {{ session('status') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            @endif

            @if ($errors->any())
                <div class="alert alert-danger login-alert" role="alert">
                    <i class="bi bi-exclamation-triangle-fill me-1"></i>
                    {{ $errors->first() }}
                </div>
            @endif

            <form method="POST" action="{{ route('admin.login.submit') }}" id="adminLoginForm" novalidate>
                @csrf

                <div class="mb-3">
                    <label for="email" class="field-label">
                        <span>Email Address</span>
                    </label>
                    <div class="input-shell">
                        <span class="input-shell-icon">
                            <i class="bi bi-envelope"></i>
                        </span>
                        <input
                            type="email"
                            id="email"
                            name="email"
                            value="{{ old('email') }}"
                            class="form-control @error('email') is-invalid @enderror"
                            placeholder="admin@spotpos.com"
                            maxlength="50"
                            required
                            autofocus
                            autocomplete="email"
                        >
                    </div>
                    <div id="loginEmailFeedback" class="invalid-feedback @error('email') d-block @enderror">@error('email'){{ $message }}@enderror</div>
                </div>

                <div class="mb-3">
                    <label for="password" class="field-label">
                        <span>Password</span>
                        <span id="capsLockHint" class="caps-hint">
                            <i class="bi bi-capslock-fill"></i> Caps Lock is on
                        </span>
                    </label>
                    <div class="input-shell">
                        <span class="input-shell-icon">
                            <i class="bi bi-lock"></i>
                        </span>
                        <input
                            type="password"
                            id="password"
                            name="password"
                            class="form-control @error('password') is-invalid @enderror"
                            placeholder="Enter your secure password"
                            maxlength="50"
                            required
                            autocomplete="current-password"
                        >
                        <button type="button" class="input-shell-action" id="togglePassword" aria-label="Show password">
                            <i class="bi bi-eye" id="togglePasswordIcon"></i>
                        </button>
                    </div>
                    <div id="loginPasswordFeedback" class="invalid-feedback @error('password') d-block @enderror">@error('password'){{ $message }}@enderror</div>
                </div>

                

                <button type="submit" class="btn btn-signin" id="loginSubmitBtn">
                    <span>Sign In to Admin Panel</span>
                    <i class="bi bi-arrow-right"></i>
                </button>
            </form>

            <div class="login-meta">
                &copy; {{ date('Y') }} {{ $appShopName ?? 'SpotPOS Admin' }}
            </div>
        </div>
    </main>
</div>
@endsection

@push('scripts')
@include('admin.auth._password_policy')
<script>
(function () {
    const validator = window.AdminAuthValidator;
    validator.bindPasswordToggle('togglePassword', 'password', 'togglePasswordIcon');

    const form = document.getElementById('adminLoginForm');
    const emailInput = document.getElementById('email');
    const passwordInput = document.getElementById('password');
    const emailFeedback = document.getElementById('loginEmailFeedback');
    const passwordFeedback = document.getElementById('loginPasswordFeedback');
    const capsLockHint = document.getElementById('capsLockHint');
    const submitBtn = document.getElementById('loginSubmitBtn');

    function checkEmail(touched = true) {
        return validator.setFieldState(emailInput, emailFeedback, validator.validateEmail(emailInput.value), touched);
    }

    function checkPassword(touched = true) {
        const val = passwordInput.value || '';
        let error = '';
        if (!val) {
            error = 'Password is required.';
        } else if (val.length > 50) {
            error = 'Password must not exceed 50 characters.';
        }
        return validator.setFieldState(passwordInput, passwordFeedback, error, touched);
    }

    function syncCapsLock(event) {
        if (!capsLockHint || typeof event.getModifierState !== 'function') return;
        capsLockHint.classList.toggle('is-visible', event.getModifierState('CapsLock'));
    }

    emailInput.addEventListener('input', function () {
        checkEmail(true);
        if (passwordInput.value) checkPassword(true);
    });

    passwordInput.addEventListener('input', function () {
        checkPassword(true);
    });

    passwordInput.addEventListener('keydown', syncCapsLock);
    passwordInput.addEventListener('keyup', syncCapsLock);
    passwordInput.addEventListener('blur', function () {
        if (capsLockHint) capsLockHint.classList.remove('is-visible');
    });

    form.addEventListener('submit', function (event) {
        const okEmail = checkEmail(true);
        const okPassword = checkPassword(true);

        if (!okEmail || !okPassword) {
            event.preventDefault();
            event.stopPropagation();
            const firstInvalid = form.querySelector('.is-invalid');
            if (firstInvalid) firstInvalid.focus();
            return;
        }

        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span><span>Signing in...</span>';
        }
    });
})();
</script>
@endpush
