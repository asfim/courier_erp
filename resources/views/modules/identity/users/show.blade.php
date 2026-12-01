@extends('layouts.app')

@section('title', $user->name)
@section('page_title', $user->name)
@section('page_subtitle', $user->email.' • '.$user->primaryRoleName())

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('users.index') }}">Users</a></li>
    <li class="breadcrumb-item active">{{ $user->name }}</li>
@endsection

@section('page_actions')
    @can('update', $user)
        <a href="{{ route('users.edit', $user) }}" class="btn btn-sm btn-primary">Edit User</a>
        <form action="{{ route('users.resend-invite', $user) }}" method="POST" class="d-inline">
            @csrf
            <button type="submit" class="btn btn-sm btn-outline-info">Generate Invite Link</button>
        </form>
        @if ($user->isLocked())
            <form action="{{ route('users.unlock', $user) }}" method="POST" class="d-inline">
                @csrf
                <button type="submit" class="btn btn-sm btn-warning">Unlock Account</button>
            </form>
        @endif
    @endcan
    @can('delete', $user)
        <form action="{{ route('users.destroy', $user) }}" method="POST" class="d-inline">
            @csrf @method('DELETE')
            <button type="button" class="btn btn-sm btn-outline-danger" data-confirm="Archive user {{ $user->name }}?">Archive</button>
        </form>
    @endcan
@endsection

@section('content')
    <div class="row g-4">
        <div class="col-lg-5">
            <div class="erp-card p-4 mb-4">
                <h6 class="fw-bold mb-3">Account Details</h6>
                <dl class="row small mb-0">
                    <dt class="col-5 text-muted">Status</dt>
                    <dd class="col-7"><span class="badge {{ $user->isLocked() ? 'text-bg-danger' : ($user->status === 'active' ? 'text-bg-success' : 'text-bg-secondary') }}">{{ $user->isLocked() ? 'Locked' : ucfirst($user->status) }}</span></dd>
                    <dt class="col-5 text-muted">Company</dt>
                    <dd class="col-7">{{ $user->company?->name ?? 'Global' }}</dd>
                    <dt class="col-5 text-muted">Primary Branch</dt>
                    <dd class="col-7">{{ $user->primaryBranch?->name ?? 'None' }}</dd>
                    <dt class="col-5 text-muted">Department</dt>
                    <dd class="col-7">{{ $user->department?->name ?? '—' }}</dd>
                    <dt class="col-5 text-muted">2FA Protection</dt>
                    <dd class="col-7">{{ $user->two_factor_enabled ? 'Enabled' : 'Disabled' }}</dd>
                    <dt class="col-5 text-muted">Last Login</dt>
                    <dd class="col-7 mb-0">{{ $user->last_login_at?->format('d M Y, h:i A') ?? 'Never' }} ({{ $user->last_login_ip ?? '—' }})</dd>
                </dl>
            </div>

            <div class="erp-card p-4">
                <h6 class="fw-bold mb-3">Authorized Branches</h6>
                @forelse ($user->branches as $br)
                    <span class="badge text-bg-light border text-dark me-1 mb-1">{{ $br->name }} ({{ $br->code }})</span>
                @empty
                    <p class="small text-muted mb-0">No branch assignments.</p>
                @endforelse
            </div>
        </div>

        <div class="col-lg-7">
            <div class="erp-card p-4 mb-4">
                <h6 class="fw-bold mb-2">Effective Permissions ({{ $user->getAllPermissions()->count() }})</h6>
                <div class="d-flex flex-wrap gap-1">
                    @foreach ($user->getAllPermissions()->take(45) as $perm)
                        <span class="badge text-bg-light border text-dark">{{ $perm->name }}</span>
                    @endforeach
                    @if ($user->getAllPermissions()->count() > 45)
                        <span class="badge text-bg-secondary">+{{ $user->getAllPermissions()->count() - 45 }} more</span>
                    @endif
                </div>
            </div>

            <div class="erp-card overflow-hidden">
                <div class="p-3 border-bottom"><h6 class="fw-bold mb-0">Recent Login History</h6></div>
                <div class="table-responsive">
                    <table class="table table-sm mb-0">
                        <thead><tr><th>Date</th><th>Status</th><th>IP</th><th>Note</th></tr></thead>
                        <tbody>
                        @forelse ($user->loginHistories as $lh)
                            <tr>
                                <td class="small">{{ $lh->logged_in_at?->format('d M Y, H:i') }}</td>
                                <td><span class="badge {{ $lh->status === 'success' ? 'text-bg-success' : 'text-bg-secondary' }}">{{ $lh->status }}</span></td>
                                <td class="small">{{ $lh->ip_address }}</td>
                                <td class="small text-muted">{{ $lh->failure_reason ?? 'OK' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-center text-muted py-3">No logins recorded yet.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endsection
