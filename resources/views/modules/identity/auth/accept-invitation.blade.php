@extends('layouts.auth')

@section('title', 'Complete Account Setup')

@section('content')
    <h1 class="h4 fw-bold mb-1">Set Up Your Password</h1>
    <p class="text-muted small mb-4">
        Welcome, <strong>{{ $invitation->user->name }}</strong> ({{ $invitation->user->email }}). Choose a strong password to activate your account.
    </p>

    <form action="{{ route('invitation.complete', $token) }}" method="POST" data-loading>
        @csrf
        <div class="mb-3">
            <label for="password" class="form-label fw-semibold small">New Password</label>
            <input type="password" id="password" name="password" class="form-control" required minlength="8">
            <div class="form-text">Minimum 8 characters including letters and numbers.</div>
        </div>

        <div class="mb-4">
            <label for="password_confirmation" class="form-label fw-semibold small">Confirm Password</label>
            <input type="password" id="password_confirmation" name="password_confirmation" class="form-control" required>
        </div>

        <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">
            <i class="bi bi-check-circle me-1"></i> Activate Account
        </button>
    </form>
@endsection
