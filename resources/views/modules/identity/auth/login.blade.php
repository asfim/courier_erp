@extends('layouts.auth')

@section('title', 'Sign In')

@section('content')
    <h1 class="h4 fw-bold mb-1">Sign in to your account</h1>
    <p class="text-muted small mb-4">Enter your authorized work email and password to continue.</p>

    <form action="{{ route('login.attempt') }}" method="POST" data-loading>
        @csrf
        <div class="mb-3">
            <label for="email" class="form-label fw-semibold small">Email Address</label>
            <div class="input-group">
                <span class="input-group-text"><i class="bi bi-envelope"></i></span>
                <input type="email" id="email" name="email" value="{{ old('email') }}" class="form-control" placeholder="name@company.com" required autofocus>
            </div>
        </div>

        <div class="mb-3">
            <label for="password" class="form-label fw-semibold small">Password</label>
            <div class="input-group">
                <span class="input-group-text"><i class="bi bi-lock"></i></span>
                <input type="password" id="password" name="password" class="form-control" placeholder="Enter your password" required>
            </div>
        </div>

        <div class="d-flex justify-content-between align-items-center mb-4">
            <div class="form-check">
                <input class="form-check-input" type="checkbox" name="remember" id="remember" value="1" @checked(old('remember'))>
                <label class="form-check-label small" for="remember">Keep me signed in</label>
            </div>
        </div>

        <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">
            <i class="bi bi-box-arrow-in-right me-1"></i> Sign In
        </button>
    </form>

    <div class="border-top mt-4 pt-3 text-center small">
        Tracking a shipment without an account?
        <a href="{{ route('public.track') }}" class="fw-semibold text-decoration-none">Open Public Parcel Tracker</a>
    </div>
@endsection
