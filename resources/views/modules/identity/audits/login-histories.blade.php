@extends('layouts.app')

@section('title', 'Login History')
@section('page_title', 'Authentication & Login History')
@section('page_subtitle', 'Monitor successful logins, failed attempts, lockouts, and API token authentications.')

@section('breadcrumbs')
    <li class="breadcrumb-item active">Login History</li>
@endsection

@section('content')
    <div class="erp-card p-3 mb-3">
        <form method="GET" action="{{ route('login-histories.index') }}" class="row g-2 align-items-center">
            <div class="col-md-5">
                <input type="text" name="search" value="{{ request('search') }}" class="form-control form-control-sm" placeholder="Search email or IP address...">
            </div>
            <div class="col-md-3">
                <select name="status" class="form-select form-select-sm">
                    <option value="">All Outcomes</option>
                    @foreach (['success', 'failed', 'locked', '2fa_required', '2fa_failed', 'logout'] as $st)
                        <option value="{{ $st }}" @selected(request('status') === $st)>{{ strtoupper($st) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-sm btn-primary">Filter</button>
                <a href="{{ route('login-histories.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>

    <div class="erp-card overflow-hidden">
        @if ($histories->isEmpty())
            <x-empty-state icon="bi-clock-history" title="No login records found" />
        @else
            <div class="table-responsive">
                <table class="table table-hover table-sm mb-0">
                    <thead><tr><th>Timestamp</th><th>User / Email</th><th>Status</th><th>IP Address</th><th>Reason / Details</th></tr></thead>
                    <tbody>
                    @foreach ($histories as $item)
                        @php
                            $badge = match($item->status) {
                                'success' => 'text-bg-success',
                                'locked', 'failed', '2fa_failed' => 'text-bg-danger',
                                '2fa_required' => 'text-bg-warning',
                                default => 'text-bg-secondary',
                            };
                        @endphp
                        <tr>
                            <td class="small text-nowrap">{{ $item->logged_in_at?->format('d M Y, H:i:s') }}</td>
                            <td class="small">
                                <div class="fw-semibold">{{ $item->user?->name ?? 'Unknown' }}</div>
                                <div class="text-muted">{{ $item->email }}</div>
                            </td>
                            <td><span class="badge {{ $badge }}">{{ strtoupper($item->status) }}</span></td>
                            <td class="small font-monospace">{{ $item->ip_address }}</td>
                            <td class="small text-muted">{{ $item->failure_reason ?? 'Normal authentication' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="p-3 border-top">{{ $histories->links() }}</div>
        @endif
    </div>
@endsection
