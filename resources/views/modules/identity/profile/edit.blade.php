@extends('layouts.app')

@section('title', 'Profile & Security')
@section('page_title', 'My Profile & Account Security')
@section('page_subtitle', 'Manage your personal contact information, password, two-factor authentication, and active sessions.')

@section('breadcrumbs')
    <li class="breadcrumb-item active">Profile &amp; Security</li>
@endsection

@section('content')
    @if (session('new_recovery_codes'))
        <div class="alert alert-warning shadow-sm mb-4">
            <h6 class="fw-bold"><i class="bi bi-key-fill me-1"></i>Save Your Two-Factor Recovery Codes</h6>
            <p class="small mb-2">Store these single-use recovery codes in a safe place. Each code works once if you lose access to your authenticator device.</p>
            <div class="row g-2">
                @foreach (session('new_recovery_codes') as $code)
                    <div class="col-6 col-md-3"><code class="d-block p-2 bg-white border rounded text-center">{{ $code }}</code></div>
                @endforeach
            </div>
        </div>
    @endif

    <div class="row g-4">
        <div class="col-lg-6">
            <div class="erp-card p-4 mb-4">
                <h5 class="fw-bold mb-3"><i class="bi bi-person-vcard me-2 text-primary"></i>Profile Information</h5>
                <form action="{{ route('profile.update') }}" method="POST" data-loading>
                    @csrf
                    @method('PUT')
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Full Name</label>
                        <input type="text" name="name" class="form-control" value="{{ old('name', $user->name) }}" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Email Address</label>
                        <input type="email" class="form-control" value="{{ $user->email }}" disabled>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Phone</label>
                        <input type="text" name="phone" class="form-control" value="{{ old('phone', $user->phone) }}">
                    </div>
                    <div class="row g-2 mb-3 small text-muted">
                        <div class="col-sm-6">Role: <strong class="text-dark">{{ $user->primaryRoleName() }}</strong></div>
                        <div class="col-sm-6">Branch: <strong class="text-dark">{{ $user->primaryBranch?->name ?? 'Global / Unassigned' }}</strong></div>
                    </div>
                    <button type="submit" class="btn btn-primary btn-sm px-3">Save Profile</button>
                </form>
            </div>

            <div class="erp-card p-4">
                <h5 class="fw-bold mb-3"><i class="bi bi-lock me-2 text-primary"></i>Change Password</h5>
                <form action="{{ route('profile.password') }}" method="POST" data-loading>
                    @csrf
                    @method('PUT')
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Current Password</label>
                        <input type="password" name="current_password" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">New Password</label>
                        <input type="password" name="password" class="form-control" required minlength="8">
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Confirm New Password</label>
                        <input type="password" name="password_confirmation" class="form-control" required>
                    </div>
                    <button type="submit" class="btn btn-outline-primary btn-sm px-3">Update Password</button>
                </form>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="erp-card p-4 mb-4">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h5 class="fw-bold mb-0"><i class="bi bi-shield-lock me-2 text-primary"></i>Two-Factor Authentication (TOTP)</h5>
                    @if ($user->two_factor_enabled)
                        <span class="badge text-bg-success">Enabled</span>
                    @else
                        <span class="badge text-bg-secondary">Disabled</span>
                    @endif
                </div>

                @if ($user->two_factor_enabled)
                    <p class="small text-muted">
                        Enabled on {{ $user->two_factor_confirmed_at?->format('d M Y, h:i A') }}.
                        Remaining recovery codes: <strong>{{ count($user->two_factor_recovery_codes ?? []) }}</strong>.
                    </p>
                    <form action="{{ route('profile.2fa.disable') }}" method="POST" data-loading>
                        @csrf
                        @method('DELETE')
                        <div class="input-group input-group-sm mb-2">
                            <input type="password" name="current_password" class="form-control" placeholder="Confirm current password to disable 2FA" required>
                            <button type="submit" class="btn btn-outline-danger">Disable 2FA</button>
                        </div>
                    </form>
                @elseif ($pendingSecret)
                    <div class="p-3 bg-light border rounded mb-3">
                        <div class="small fw-semibold mb-1">1. Add Secret Key to Authenticator App (Google Authenticator / Authy)</div>
                        <div class="font-monospace small bg-white p-2 border rounded user-select-all mb-2">{{ $pendingSecret }}</div>
                        <div class="small text-muted text-break">URI: <code>{{ $pendingUri }}</code></div>
                    </div>
                    <form action="{{ route('profile.2fa.confirm') }}" method="POST" data-loading>
                        @csrf
                        <label class="form-label small fw-semibold">2. Enter 6-Digit Verification Code</label>
                        <div class="input-group">
                            <input type="text" name="code" class="form-control font-monospace" maxlength="6" placeholder="123456" required>
                            <button type="submit" class="btn btn-success">Verify &amp; Activate 2FA</button>
                        </div>
                    </form>
                @else
                    <p class="small text-muted">Protect your ERP account with a time-based 6-digit authenticator code and backup recovery codes.</p>
                    <form action="{{ route('profile.2fa.initiate') }}" method="POST">
                        @csrf
                        <button type="submit" class="btn btn-primary btn-sm">Set Up Two-Factor Authentication</button>
                    </form>
                @endif
            </div>

            <div class="erp-card p-4">
                <h5 class="fw-bold mb-3"><i class="bi bi-laptop me-2 text-primary"></i>Active Browser Sessions</h5>
                <div class="table-responsive">
                    <table class="table table-sm mb-0">
                        <thead>
                        <tr>
                            <th>IP Address</th>
                            <th>Last Active</th>
                            <th class="text-end">Action</th>
                        </tr>
                        </thead>
                        <tbody>
                        @forelse ($activeSessions as $sess)
                            <tr>
                                <td>
                                    <div class="fw-semibold small">{{ $sess->ip_address ?? 'Unknown' }}</div>
                                    <div class="text-muted text-truncate" style="max-width: 210px; font-size: 0.75rem;">{{ $sess->user_agent }}</div>
                                </td>
                                <td class="small">
                                    {{ \Carbon\Carbon::createFromTimestamp($sess->last_activity)->diffForHumans() }}
                                    @if ($sess->is_current)
                                        <span class="badge text-bg-info">Current</span>
                                    @endif
                                </td>
                                <td class="text-end">
                                    @if (! $sess->is_current)
                                        <form action="{{ route('profile.sessions.revoke', $sess->id) }}" method="POST" class="d-inline">
                                            @csrf
                                            @method('DELETE')
                                            <button type="button" class="btn btn-sm btn-outline-danger" data-confirm="Terminate this active session?">Revoke</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="text-muted small">No database session records found.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="erp-card p-4 mt-4">
        <h5 class="fw-bold mb-3"><i class="bi bi-clock-history me-2 text-primary"></i>Recent Login Activity</h5>
        <div class="table-responsive">
            <table class="table table-hover table-sm mb-0">
                <thead>
                <tr>
                    <th>Timestamp</th>
                    <th>Status</th>
                    <th>IP Address</th>
                    <th>Details</th>
                </tr>
                </thead>
                <tbody>
                @forelse ($recentLogins as $log)
                    <tr>
                        <td class="small">{{ $log->logged_in_at?->format('d M Y, h:i:s A') }}</td>
                        <td>
                            @php
                                $badge = match($log->status) {
                                    'success' => 'text-bg-success',
                                    'locked', 'failed', '2fa_failed' => 'text-bg-danger',
                                    '2fa_required' => 'text-bg-warning',
                                    default => 'text-bg-secondary',
                                };
                            @endphp
                            <span class="badge {{ $badge }}">{{ strtoupper($log->status) }}</span>
                        </td>
                        <td class="small">{{ $log->ip_address }}</td>
                        <td class="small text-muted">{{ $log->failure_reason ?? 'Authenticated session' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="text-muted small text-center py-3">No login history recorded yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
