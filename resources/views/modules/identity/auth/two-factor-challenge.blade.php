@extends('layouts.auth')

@section('title', 'Two-Factor Verification')

@section('content')
    <h1 class="h4 fw-bold mb-1">Two-Factor Authentication</h1>
    <p class="text-muted small mb-4">Enter the 6-digit code from your authenticator app or one of your recovery codes.</p>

    <form action="{{ route('two-factor.verify') }}" method="POST" data-loading>
        @csrf
        <div class="mb-4">
            <label for="code" class="form-label fw-semibold small">Authenticator or Recovery Code</label>
            <input type="text" id="code" name="code" class="form-control form-control-lg text-center font-monospace" placeholder="123456 or XXXXX-XXXXX" required autofocus>
        </div>

        <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold mb-3">
            <i class="bi bi-shield-check me-1"></i> Verify &amp; Continue
        </button>
    </form>

    <form action="{{ route('logout') }}" method="POST">
        @csrf
        <button type="submit" class="btn btn-outline-secondary btn-sm w-100">Cancel and Sign Out</button>
    </form>
@endsection
