<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Dashboard') - {{ config('app.name') }}</title>
    <link rel="icon" type="image/png" href="{{ asset('user_assets/img/logo/favicon.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="{{ asset('css/admin.css') }}?v={{ filemtime(public_path('css/admin.css')) }}" rel="stylesheet">
    @stack('styles')
    <script>
        (function () {
            try {
                if (window.innerWidth >= 992 && localStorage.getItem('spotpos_sidebar_collapsed') === '1') {
                    document.documentElement.classList.add('sidebar-collapsed');
                }
            } catch (e) {}
        })();
    </script>
</head>
<body>
<div class="sidebar-backdrop" id="sidebarBackdrop"></div>

<div class="admin-wrapper">
    <!-- Left Sidebar -->
    <aside class="admin-sidebar" id="adminSidebar">
        <a href="{{ auth()->user()?->isStallHandler() ? route('admin.stall.counter') : route('admin.dashboard') }}" class="sidebar-brand">
            @if (! empty($appShopLogoUrl))
                <div class="sidebar-brand-logo">
                    <img src="{{ $appShopLogoUrl }}" alt="{{ $appShopName ?? 'Shop Logo' }}">
                </div>
            @else
                <div class="sidebar-brand-icon">
                    <i class="bi bi-qr-code-scan"></i>
                </div>
            @endif
            <div class="overflow-hidden sidebar-brand-text">
                <div class="fw-bold text-truncate" style="font-size: 0.96rem;">{{ $appShopName ?? 'SpotPOS Admin' }}</div>
                <div class="text-secondary text-truncate" style="font-size: 0.72rem;">QR Ordering Console</div>
            </div>
        </a>

        <button type="button"
                class="sidebar-collapse-btn d-none d-lg-inline-flex"
                id="sidebarCollapseBtn"
                aria-label="Toggle sidebar"
                aria-expanded="true"
                title="Collapse sidebar">
            <i class="bi bi-chevron-double-left"></i>
        </button>

        <nav class="sidebar-nav">
            @php($navUser = auth()->user())
            @php($isSuperNav = $navUser && $navUser->isSuperAdmin())
            @php($isStrictSuperNav = $navUser && $navUser->isStrictSuperAdmin())

            <div class="sidebar-section-label">Operations</div>
            @if ($isSuperNav)
                <a href="{{ route('admin.dashboard') }}" class="sidebar-link {{ request()->routeIs('admin.dashboard') ? 'active' : '' }}">
                    <i class="bi bi-grid-1x2-fill"></i>
                    <span>Dashboard</span>
                </a>
            @endif
            @if ($navUser && $navUser->isStallHandler())
                <a href="{{ route('admin.stall.counter') }}" class="sidebar-link {{ request()->routeIs('admin.stall.counter') ? 'active' : '' }}">
                    <i class="bi bi-display-fill"></i>
                    <span>Spot Counter</span>
                </a>
                <a href="{{ route('admin.stall.products.index') }}" class="sidebar-link {{ request()->routeIs('admin.stall.products.*') ? 'active' : '' }}">
                    <i class="bi bi-box-seam-fill"></i>
                    <span>Products</span>
                </a>
            @endif
            @if ($isSuperNav)
                <a href="{{ route('admin.products.index') }}" class="sidebar-link {{ request()->routeIs('admin.products.*') ? 'active' : '' }}">
                    <i class="bi bi-box-seam-fill"></i>
                    <span>Products</span>
                </a>
                <a href="{{ route('admin.events.index') }}" class="sidebar-link {{ request()->routeIs('admin.events.*') ? 'active' : '' }}">
                    <i class="bi bi-calendar-event-fill"></i>
                    <span>Events</span>
                </a>
            @endif
            <a href="{{ route('admin.orders.index') }}" class="sidebar-link {{ request()->routeIs('admin.orders.*') ? 'active' : '' }}">
                <i class="bi bi-receipt-cutoff"></i>
                <span>Orders</span>
            </a>
            <a href="{{ route('admin.tokens.index') }}" class="sidebar-link {{ request()->routeIs('admin.tokens.index') ? 'active' : '' }}">
                <i class="bi bi-ticket-perforated-fill"></i>
                <span>Tokens</span>
            </a>
            <a href="{{ route('admin.tokens.order-management') }}" class="sidebar-link {{ request()->routeIs('admin.tokens.order-management') ? 'active' : '' }}" @if ($isSuperNav) style="display: none;" @endif>
                <i class="bi bi-card-checklist"></i>
                <span>Token Orders</span>
            </a>
            <a href="{{ route('admin.payments.index') }}" class="sidebar-link {{ request()->routeIs('admin.payments.*') ? 'active' : '' }}">
                <i class="bi bi-credit-card-2-front-fill"></i>
                <span>Payments</span>
            </a>

            @if ($isStrictSuperNav || $isSuperNav)
                <div class="sidebar-section-label mt-3">{{ $isStrictSuperNav ? 'Analytics & System' : 'System' }}</div>
                @if ($isStrictSuperNav)
                    <a href="{{ route('admin.analytics.orders') }}" class="sidebar-link {{ request()->routeIs('admin.analytics.orders') ? 'active' : '' }}">
                        <i class="bi bi-bar-chart-line-fill"></i>
                        <span>Order Analytics</span>
                    </a>
                    <a href="{{ route('admin.analytics.sales') }}" class="sidebar-link {{ request()->routeIs('admin.analytics.sales') ? 'active' : '' }}">
                        <i class="bi bi-graph-up-arrow"></i>
                        <span>Sales Analytics</span>
                    </a>
                @endif
                @if ($isSuperNav)
                    <a href="{{ route('admin.users.index') }}" class="sidebar-link {{ request()->routeIs('admin.users.*') ? 'active' : '' }}">
                        <i class="bi bi-people-fill"></i>
                        <span>Stall Handlers</span>
                    </a>
                    <a href="{{ route('admin.settings.index') }}" class="sidebar-link {{ request()->routeIs('admin.settings.*') ? 'active' : '' }}">
                        <i class="bi bi-gear-fill"></i>
                        <span>Settings</span>
                    </a>
                @endif
            @endif

            @if ($navUser && $navUser->isStallHandler())
                <div class="sidebar-section-label mt-3">Logs</div>
                <a href="{{ route('admin.stall.logs') }}" class="sidebar-link {{ request()->routeIs('admin.stall.logs') ? 'active' : '' }}">
                    <i class="bi bi-journal-text"></i>
                    <span>Logs</span>
                </a>
            @endif

           
        </nav>
    </aside>

    <!-- Main Area -->
    <div class="admin-main">
        <header class="admin-topbar">
            <div class="d-flex align-items-center gap-3">
                <button class="btn btn-light border btn-icon d-lg-none" type="button" id="sidebarToggleBtn" aria-label="Toggle Menu">
                    <i class="bi bi-list fs-5"></i>
                </button>
                <div>
                    <h2 class="h6 fw-bold mb-0">@yield('page-title', 'Dashboard')</h2>
                    @hasSection('page-subtitle')
                        <div class="text-secondary" style="font-size: 0.76rem;">@yield('page-subtitle')</div>
                    @endif
                </div>
            </div>

            <div class="d-flex align-items-center gap-3">
                @if (auth()->user()?->isStallHandler() && ($handlerAssignedEvents ?? collect())->isNotEmpty())
                    @if ($handlerAssignedEvents->count() > 1)
                        <div class="dropdown">
                            <button class="btn btn-sm btn-outline-primary rounded-pill d-flex align-items-center gap-2 px-3 py-1" type="button" data-bs-toggle="dropdown" aria-expanded="false" title="Active Stall Workspace">
                                <i class="bi bi-shop-window"></i>
                                <span class="fw-semibold text-truncate" style="max-width: 180px;">
                                    {{ $activeStallEvent ? $activeStallEvent->name : 'Select Stall' }}
                                </span>
                                <i class="bi bi-chevron-down small"></i>
                            </button>
                            <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0 mt-2" style="min-width: 260px;">
                                <li class="px-3 py-2 border-bottom">
                                    <div class="fw-semibold small text-dark">Switch Active Stall</div>
                                    <div class="text-secondary" style="font-size: 0.72rem;">{{ $handlerAssignedEvents->count() }} assigned stalls</div>
                                </li>
                                @foreach ($handlerAssignedEvents as $assignedEv)
                                    @php($isActiveSwitch = $activeStallEvent && (int) $activeStallEvent->id === (int) $assignedEv->id)
                                    <li>
                                        <form method="POST" action="{{ route('admin.stall.switch-event') }}">
                                            @csrf
                                            <input type="hidden" name="event_id" value="{{ $assignedEv->id }}">
                                            <input type="hidden" name="_redirect_back" value="1">
                                            <button type="submit" class="dropdown-item small py-2 d-flex align-items-center justify-content-between gap-2 {{ $isActiveSwitch ? 'active' : '' }}">
                                                <span class="min-w-0 text-truncate">
                                                    <span class="fw-semibold d-block text-truncate">{{ $assignedEv->name }}</span>
                                                    <span class="d-block text-truncate {{ $isActiveSwitch ? 'text-white-50' : 'text-secondary' }}" style="font-size: 0.7rem;">
                                                        {{ $assignedEv->place }} &bull; {{ $assignedEv->code }}
                                                    </span>
                                                </span>
                                                @if ($isActiveSwitch)
                                                    <i class="bi bi-check-lg flex-shrink-0"></i>
                                                @elseif (! $assignedEv->is_active)
                                                    <span class="badge-soft badge-soft-secondary flex-shrink-0" style="font-size: 0.65rem;">Ended</span>
                                                @endif
                                            </button>
                                        </form>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @elseif ($activeStallEvent)
                        <div class="d-none d-md-flex align-items-center gap-2 px-3 py-1 rounded-pill border bg-light small" title="Assigned Stall">
                            <i class="bi bi-shop-window text-primary"></i>
                            <span class="fw-semibold text-dark text-truncate" style="max-width: 180px;">{{ $activeStallEvent->name }}</span>
                        </div>
                    @endif
                @endif
                <div id="autoPrintTopbarPill" class="d-none align-items-center gap-2 px-2 py-1 rounded-pill border bg-light small" title="Stall Auto-Print Status">
                    <span class="rounded-circle bg-success d-inline-block" id="autoPrintTopbarDot" style="width: 8px; height: 8px;"></span>
                    <span class="fw-semibold text-dark" id="autoPrintTopbarText" style="font-size: 0.74rem;">Auto-Print Ready</span>
                </div>
                <div class="dropdown">
                    <button class="btn btn-light border rounded-pill d-flex align-items-center gap-2 py-1 px-2" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <span class="rounded-circle bg-primary text-white d-inline-flex align-items-center justify-content-center fw-bold" style="width: 28px; height: 28px; font-size: 0.78rem;">
                            {{ strtoupper(substr(auth()->user()->name ?? 'A', 0, 1)) }}
                        </span>
                        <span class="small fw-medium d-none d-sm-inline">{{ auth()->user()->name ?? 'Admin' }}</span>
                        <i class="bi bi-chevron-down small text-secondary"></i>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0 mt-2">
                        <li class="px-3 py-2 border-bottom">
                            <div class="fw-semibold small">{{ auth()->user()->name }}</div>
                            <div class="text-secondary" style="font-size: 0.75rem;">{{ auth()->user()->email }}</div>
                        </li>
                        @if (auth()->user()->isSuperAdmin())
                            <li>
                                <a class="dropdown-item small py-2" href="{{ route('admin.settings.index') }}">
                                    <i class="bi bi-gear me-2 text-secondary"></i> Settings
                                </a>
                            </li>
                            <li><hr class="dropdown-divider my-1"></li>
                        @endif
                        <li>
                            <form method="POST" action="{{ route('admin.logout') }}">
                                @csrf
                                <button type="submit" class="dropdown-item small py-2 text-danger">
                                    <i class="bi bi-box-arrow-right me-2"></i> Logout
                                </button>
                            </form>
                        </li>
                    </ul>
                </div>
            </div>
        </header>

        <main class="admin-content">
            @if ($errors->any())
                <div class="alert alert-danger alert-dismissible fade show mb-4" role="alert">
                    <div class="fw-semibold small mb-1"><i class="bi bi-exclamation-octagon-fill me-1"></i> Please check the form errors:</div>
                    <ul class="mb-0 small ps-3">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            @endif

            @yield('content')
        </main>

        <footer class="admin-footer">
            <div>
                {{ date('Y') }} &copy;. All Rights Reserved BY {{ strtoupper($appShopName ?? config('app.name', 'SPOTPOS')) }}
            </div>
            <div>
                Designed &amp; Developed By
                <a href="https://relaxplzz.com/" target="_blank" rel="noopener noreferrer" class="admin-footer-brand">RELAXPLZZ TECHNOLOGY</a>
            </div>
        </footer>
    </div>
</div>

<!-- Confirmation Modal -->
<div class="modal fade" id="confirmActionModal" tabindex="-1" aria-labelledby="confirmActionModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width: 480px;">
        <div class="modal-content border-0 shadow-lg rounded-3">
            <div class="modal-header border-bottom-0 px-4 pt-4 pb-2">
                <h5 class="modal-title fs-5 fw-bold" id="confirmActionModalTitle">Confirm Delete</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body px-4 pt-1 pb-3">
                <p class="mb-0 text-secondary" style="font-size: 0.95rem; line-height: 1.55;" id="confirmActionModalMessage">Are you sure you want to proceed?</p>
            </div>
            <div class="modal-footer border-top-0 px-4 pb-4 pt-2 gap-2">
                <button type="button" class="btn btn-outline-secondary px-4" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-danger px-4" id="confirmActionModalSubmit">Delete</button>
            </div>
        </div>
    </div>
</div>

@include('admin.tokens._modal')

<!-- Toast Container -->
<div class="toast-container position-fixed bottom-0 end-0 p-3" style="z-index: 1090;">
    @if (session('success'))
        <div class="toast align-items-center text-bg-success border-0 shadow" role="alert" aria-live="assertive" aria-atomic="true">
            <div class="d-flex">
                <div class="toast-body small fw-medium">
                    <i class="bi bi-check-circle-fill me-1"></i> {{ session('success') }}
                </div>
                <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
            </div>
        </div>
    @endif

    @if (session('error'))
        <div class="toast align-items-center text-bg-danger border-0 shadow" role="alert" aria-live="assertive" aria-atomic="true">
            <div class="d-flex">
                <div class="toast-body small fw-medium">
                    <i class="bi bi-exclamation-triangle-fill me-1"></i> {{ session('error') }}
                </div>
                <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
            </div>
        </div>
    @endif

    @if (session('warning'))
        <div class="toast align-items-center text-bg-warning border-0 shadow" role="alert" aria-live="assertive" aria-atomic="true">
            <div class="d-flex">
                <div class="toast-body small fw-medium">
                    <i class="bi bi-exclamation-circle-fill me-1"></i> {{ session('warning') }}
                </div>
                <button type="button" class="btn-close me-2 m-auto" data-bs-dismiss="toast"></button>
            </div>
        </div>
    @endif
</div>

<div id="spotposAutoPrintBootstrap" class="d-none" data-config='@json($stallAutoPrintConfig ?? null)'></div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script src="{{ asset('js/admin.js') }}?v={{ filemtime(public_path('js/admin.js')) }}"></script>
@stack('scripts')
</body>
</html>
