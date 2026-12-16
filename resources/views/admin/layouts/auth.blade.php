<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Admin Sign In') - {{ config('app.name') }}</title>
    @if (! empty($appFaviconUrl))
        <link rel="icon" type="image/png" href="{{ $appFaviconUrl }}">
        <link rel="shortcut icon" type="image/png" href="{{ $appFaviconUrl }}">
        <link rel="apple-touch-icon" href="{{ $appFaviconUrl }}">
    @endif
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: linear-gradient(135deg, #f8fafc 0%, #eef2ff 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #0f172a;
        }
        .auth-card {
            width: 100%;
            max-width: @yield('card-max-width', '440px');
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 16px;
            box-shadow: 0 20px 45px -15px rgba(15, 23, 42, 0.08);
            padding: 2.25rem;
        }
        .brand-badge {
            width: 48px;
            height: 48px;
            border-radius: 12px;
            background: linear-gradient(135deg, #4f46e5, #6366f1);
            color: #ffffff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 1.35rem;
            box-shadow: 0 8px 20px -6px rgba(79, 70, 229, 0.5);
        }
        .form-control {
            padding: 0.65rem 0.9rem;
            border-radius: 10px;
            border-color: #cbd5e1;
            font-size: 0.94rem;
        }
        .form-control:focus {
            border-color: #6366f1;
            box-shadow: 0 0 0 0.2rem rgba(99, 102, 241, 0.15);
        }
        .btn:not(.btn-link) {
            border-radius: 9999px;
        }
        .btn-primary {
            background: #4f46e5;
            border-color: #4f46e5;
            padding: 0.68rem 1.25rem;
            border-radius: 9999px;
            font-weight: 600;
        }
        .btn-primary:hover, .btn-primary:focus {
            background: #4338ca;
            border-color: #4338ca;
        }
        .password-checklist {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 0.75rem 0.9rem;
        }
        .password-rule {
            font-size: 0.78rem;
            color: #64748b;
            display: flex;
            align-items: center;
            gap: 0.45rem;
            transition: color 0.15s ease;
        }
        .password-rule.is-met {
            color: #15803d;
            font-weight: 500;
        }
        .password-rule.is-failed {
            color: #b91c1c;
        }
        .strength-bar-track {
            height: 6px;
            background: #e2e8f0;
            border-radius: 999px;
            overflow: hidden;
        }
        .strength-bar-fill {
            height: 100%;
            width: 0%;
            transition: width 0.2s ease, background-color 0.2s ease;
        }
    </style>
    @stack('styles')
</head>
<body class="@yield('body-class')">
    @hasSection('auth-shell')
        @yield('auth-shell')
    @else
        <div class="container px-3 py-4 d-flex justify-content-center">
            <div class="auth-card">
                <div class="text-center mb-4">
                    <div class="brand-badge mb-3">
                        <i class="bi bi-qr-code-scan"></i>
                    </div>
                    <h1 class="h4 fw-bold mb-1">@yield('heading', 'SpotPOS Admin')</h1>
                    <p class="text-secondary small mb-0">@yield('subheading', 'QR Shop Ordering & Management System')</p>
                </div>

                @if (session('success'))
                    <div class="alert alert-success alert-dismissible fade show small" role="alert">
                        <i class="bi bi-check-circle-fill me-1"></i> {{ session('success') }}
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                @endif

                @if (session('status'))
                    <div class="alert alert-info alert-dismissible fade show small" role="alert">
                        <i class="bi bi-info-circle-fill me-1"></i> {{ session('status') }}
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                @endif

                @if ($errors->any())
                    <div class="alert alert-danger small" role="alert">
                        <i class="bi bi-exclamation-triangle-fill me-1"></i>
                        {{ $errors->first() }}
                    </div>
                @endif

                @yield('content')
            </div>
        </div>
    @endif

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    @stack('scripts')
</body>
</html>
