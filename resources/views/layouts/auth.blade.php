<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Sign In') — {{ config('app.name') }}</title>
    <link rel="stylesheet" href="{{ asset('assets/vendor/bootstrap/css/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/vendor/bootstrap-icons/font/bootstrap-icons.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/erp.css') }}">
</head>
<body class="bg-light">
<div class="min-vh-100 d-flex align-items-center justify-content-center p-3">
    <div class="container" style="max-width: 960px;">
        <div class="card border-0 shadow-lg overflow-hidden rounded-4">
            <div class="row g-0">
                <div class="col-lg-5 bg-dark text-white p-4 p-lg-5 d-flex flex-column justify-content-between" style="background: linear-gradient(155deg, #0f172a 0%, #1d4ed8 100%);">
                    <div>
                        <div class="d-flex align-items-center gap-2 mb-4">
                            <span class="erp-brand-icon"><i class="bi bi-box-seam-fill"></i></span>
                            <span class="fw-bold fs-5">{{ config('app.name') }}</span>
                        </div>
                        <h2 class="h4 fw-bold mb-3">Enterprise Courier &amp; Logistics ERP</h2>
                        <p class="small text-white-50 mb-4">
                            Multi-company, multi-branch operations with strict RBAC isolation, double-entry financial integrity, and end-to-end parcel lifecycle control.
                        </p>
                    </div>
                    <div class="small text-white-50 border-top border-white border-opacity-25 pt-3">
                        <div><i class="bi bi-shield-lock me-2"></i>Role &amp; Branch-Scoped Security</div>
                        <div class="mt-1"><i class="bi bi-key me-2"></i>TOTP Two-Factor &amp; Session Audit</div>
                    </div>
                </div>
                <div class="col-lg-7 bg-white p-4 p-lg-5">
                    @if (session('success'))
                        <div class="alert alert-success small">{{ session('success') }}</div>
                    @endif
                    @if ($errors->any())
                        <div class="alert alert-danger small">
                            @foreach ($errors->all() as $error)
                                <div>{{ $error }}</div>
                            @endforeach
                        </div>
                    @endif
                    @yield('content')
                </div>
            </div>
        </div>
    </div>
</div>
<script src="{{ asset('assets/vendor/bootstrap/js/bootstrap.bundle.min.js') }}"></script>
</body>
</html>
