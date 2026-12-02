<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#0f172a">
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <link rel="icon" type="image/svg+xml" href="{{ asset('assets/icons/pwa-icon.svg') }}">
    <title>@yield('title', 'Dashboard') — {{ config('app.name') }}</title>
    <link rel="stylesheet" href="{{ asset('assets/vendor/bootstrap/css/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/vendor/bootstrap-icons/font/bootstrap-icons.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/erp.css') }}">
    @stack('styles')
</head>
<body>
<div class="erp-wrapper">
    <aside class="erp-sidebar">
        <a href="{{ route('dashboard') }}" class="erp-brand">
            <span class="erp-brand-icon"><i class="bi bi-box-seam-fill"></i></span>
            <span class="erp-brand-text text-truncate">{{ config('app.name') }}</span>
        </a>

        <nav class="erp-nav-scroll" aria-label="Primary Sidebar">
            @foreach ($erpMenu ?? [] as $section)
                <div class="erp-nav-heading">{{ $section['heading'] }}</div>
                @foreach ($section['items'] as $item)
                    <a href="{{ route($item['route']) }}"
                       class="erp-nav-link {{ request()->routeIs($item['active']) ? 'active' : '' }}"
                       title="{{ $item['label'] }}">
                        <i class="bi {{ $item['icon'] }}"></i>
                        <span class="erp-nav-label text-truncate">{{ $item['label'] }}</span>
                    </a>
                @endforeach
            @endforeach
        </nav>

        <div class="p-3 border-top border-secondary border-opacity-25 small text-secondary">
            <div class="erp-nav-label">
                <div class="fw-semibold text-light text-truncate">{{ auth()->user()->name }}</div>
                <div class="text-truncate">{{ auth()->user()->primaryRoleName() }}</div>
            </div>
        </div>
    </aside>

    <div class="erp-backdrop" id="erpBackdrop"></div>

    <div class="erp-main">
        <header class="erp-topbar">
            <div class="d-flex align-items-center gap-2">
                <button class="btn btn-sm btn-outline-secondary d-lg-none" type="button" id="sidebarToggleMobile" aria-label="Toggle Menu">
                    <i class="bi bi-list fs-5"></i>
                </button>
                <button class="btn btn-sm btn-outline-secondary d-none d-lg-inline-flex" type="button" id="sidebarToggleDesktop" aria-label="Collapse Sidebar">
                    <i class="bi bi-layout-sidebar"></i>
                </button>
                <nav aria-label="breadcrumb" class="d-none d-md-block ms-2">
                    <ol class="breadcrumb mb-0 small">
                        <li class="breadcrumb-item"><a href="{{ route('dashboard') }}" class="text-decoration-none">ERP</a></li>
                        @yield('breadcrumbs')
                    </ol>
                </nav>
            </div>

            <div class="d-flex align-items-center gap-2">
                @if (($accessibleCompanies ?? collect())->count() > 1 || ($accessibleBranches ?? collect())->count() > 1)
                    <form action="{{ route('context.switch') }}" method="POST" class="d-none d-md-flex align-items-center gap-2">
                        @csrf
                        @if (($accessibleCompanies ?? collect())->count() > 1)
                            <select name="company_id" class="form-select form-select-sm" style="max-width: 170px;" onchange="this.form.submit()" aria-label="Active Company">
                                @foreach ($accessibleCompanies as $comp)
                                    <option value="{{ $comp->id }}" @selected((int) ($activeCompanyId ?? 0) === (int) $comp->id)>
                                        {{ $comp->code }} — {{ $comp->name }}
                                    </option>
                                @endforeach
                            </select>
                        @endif
                        @if (($accessibleBranches ?? collect())->count() > 0)
                            <select name="branch_id" class="form-select form-select-sm" style="max-width: 190px;" onchange="this.form.submit()" aria-label="Active Branch">
                                @foreach ($accessibleBranches as $br)
                                    <option value="{{ $br->id }}" @selected((int) ($activeBranchId ?? 0) === (int) $br->id)>
                                        {{ $br->code }} — {{ $br->name }}
                                    </option>
                                @endforeach
                            </select>
                        @endif
                    </form>
                @elseif (auth()->user()->primaryBranch)
                    <span class="badge text-bg-light border text-dark d-none d-md-inline-flex align-items-center gap-1 py-2 px-2">
                        <i class="bi bi-geo-alt text-primary"></i>
                        {{ auth()->user()->primaryBranch->name }}
                    </span>
                @endif

                <span id="erpNetworkBadge" class="badge text-bg-light border text-success d-none d-md-inline-flex align-items-center gap-1" title="PWA Network Status">
                    <i class="bi bi-wifi"></i> Online
                </span>
                <button type="button" id="erpOfflineSyncBtn" data-sync-url="{{ route('pwa.offline-sync') }}" class="btn btn-sm btn-warning d-none" title="Synchronize offline queue">
                    <i class="bi bi-arrow-repeat me-1"></i>Sync (<span id="erpOfflineQueueCount">0</span>)
                </button>

                @if (\Illuminate\Support\Facades\Route::has('notifications.index'))
                    @php
                        $unreadNotificationCount = \Illuminate\Support\Facades\Schema::hasTable('notification_logs')
                            ? \App\Modules\Integration\Models\NotificationLog::query()
                                ->where('user_id', auth()->id())
                                ->where('channel', 'database')
                                ->whereNull('read_at')
                                ->count()
                            : 0;
                    @endphp
                    <a href="{{ route('notifications.index') }}" class="btn btn-sm btn-outline-secondary position-relative" aria-label="Notifications" title="Notifications">
                        <i class="bi bi-bell"></i>
                        @if ($unreadNotificationCount > 0)
                            <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger">
                                {{ $unreadNotificationCount > 99 ? '99+' : $unreadNotificationCount }}
                            </span>
                        @endif
                    </a>
                @endif

                <div class="dropdown">
                    <button class="btn btn-sm btn-outline-secondary dropdown-toggle d-flex align-items-center gap-2" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="bi bi-person-circle"></i>
                        <span class="d-none d-sm-inline">{{ auth()->user()->name }}</span>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                        <li class="px-3 py-2 border-bottom">
                            <div class="fw-semibold small">{{ auth()->user()->name }}</div>
                            <div class="text-muted small">{{ auth()->user()->email }}</div>
                            <span class="badge text-bg-primary mt-1">{{ auth()->user()->primaryRoleName() }}</span>
                        </li>
                        <li>
                            <a class="dropdown-item py-2" href="{{ route('profile.edit') }}">
                                <i class="bi bi-shield-check me-2"></i>Profile &amp; 2FA Security
                            </a>
                        </li>
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            <form action="{{ route('logout') }}" method="POST">
                                @csrf
                                <button type="submit" class="dropdown-item text-danger py-2">
                                    <i class="bi bi-box-arrow-right me-2"></i>Sign Out
                                </button>
                            </form>
                        </li>
                    </ul>
                </div>
            </div>
        </header>

        <main class="erp-content">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <div>
                    <h1 class="h4 fw-bold mb-0">@yield('page_title', 'Dashboard')</h1>
                    @hasSection('page_subtitle')
                        <p class="text-muted small mb-0">@yield('page_subtitle')</p>
                    @endif
                </div>
                <div class="d-flex flex-wrap gap-2">
                    @yield('page_actions')
                </div>
            </div>

            @if ($errors->any())
                <div class="alert alert-danger alert-dismissible fade show shadow-sm" role="alert">
                    <div class="fw-semibold mb-1"><i class="bi bi-exclamation-triangle-fill me-1"></i>Please correct the following issues:</div>
                    <ul class="mb-0 small">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            @endif

            @if (session('invitation_url'))
                <div class="alert alert-info shadow-sm" role="alert">
                    <div class="fw-semibold mb-1"><i class="bi bi-link-45deg me-1"></i>One-Time Secure Onboarding Invitation Link</div>
                    <div class="small mb-2">Share this secure setup link with the employee (expires in {{ config('erp.security.invitation_expiry_hours', 48) }} hours):</div>
                    <code class="d-block p-2 bg-white border rounded user-select-all">{{ session('invitation_url') }}</code>
                </div>
            @endif

            @yield('content')
        </main>

        <footer class="erp-footer d-flex flex-wrap justify-content-between align-items-center gap-2">
            <span>&copy; {{ date('Y') }} {{ config('app.name') }}. Currency: {{ config('erp.currency') }} &bull; Timezone: {{ config('app.timezone') }}</span>
            <span>Enterprise Logistics ERP &bull; Production v1.0</span>
        </footer>
    </div>
</div>

{{-- Toast Notifications --}}
<div class="toast-container position-fixed bottom-0 end-0 p-3" style="z-index: 1080;">
    @foreach (['success' => 'text-bg-success', 'status' => 'text-bg-success', 'info' => 'text-bg-primary', 'warning' => 'text-bg-warning', 'error' => 'text-bg-danger'] as $flashKey => $toastClass)
        @if (session($flashKey))
            <div class="toast align-items-center {{ $toastClass }} border-0" role="alert" aria-live="assertive" aria-atomic="true">
                <div class="d-flex">
                    <div class="toast-body">{{ session($flashKey) }}</div>
                    <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
                </div>
            </div>
        @endif
    @endforeach
</div>

{{-- Confirmation Modal --}}
<div class="modal fade" id="erpConfirmModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-exclamation-circle text-danger me-2"></i>Confirm Action</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="erpConfirmMessage">Are you sure you want to proceed?</div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-danger" id="erpConfirmSubmit">Confirm</button>
            </div>
        </div>
    </div>
</div>

<script src="{{ asset('assets/vendor/bootstrap/js/bootstrap.bundle.min.js') }}"></script>
<script src="{{ asset('assets/vendor/chartjs/chart.umd.min.js') }}"></script>
<script src="{{ asset('assets/js/erp.js') }}"></script>
<script src="{{ asset('assets/js/pwa-sync.js') }}"></script>
@stack('scripts')
</body>
</html>
