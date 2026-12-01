@extends('layouts.app')

@section('title', 'Audit Logs')
@section('page_title', 'Immutable System Audit Trail')
@section('page_subtitle', 'Track all configuration changes, user updates, branch assignments, and security events.')

@section('breadcrumbs')
    <li class="breadcrumb-item active">Audit Logs</li>
@endsection

@section('content')
    <div class="erp-card p-3 mb-3">
        <form method="GET" action="{{ route('audit-logs.index') }}" class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label small fw-semibold mb-1">Search</label>
                <input type="text" name="search" value="{{ request('search') }}" class="form-control form-control-sm" placeholder="Description, IP, entity...">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1">Event</label>
                <select name="event" class="form-select form-select-sm">
                    <option value="">All Events</option>
                    @foreach ($events as $ev)
                        <option value="{{ $ev }}" @selected(request('event') === $ev)>{{ $ev }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1">Module</label>
                <select name="module" class="form-select form-select-sm">
                    <option value="">All Modules</option>
                    @foreach ($modules as $mod)
                        <option value="{{ $mod }}" @selected(request('module') === $mod)>{{ $mod }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1">From</label>
                <input type="date" name="from_date" value="{{ request('from_date') }}" class="form-control form-control-sm">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1">To</label>
                <input type="date" name="to_date" value="{{ request('to_date') }}" class="form-control form-control-sm">
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-sm btn-primary">Filter</button>
                <a href="{{ route('audit-logs.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>

    <div class="erp-card overflow-hidden">
        @if ($logs->isEmpty())
            <x-empty-state icon="bi-journal-check" title="No audit records found" />
        @else
            <div class="table-responsive">
                <table class="table table-hover table-sm mb-0">
                    <thead><tr><th>Time</th><th>Actor</th><th>Module / Event</th><th>Description</th><th>IP</th><th>Changes</th></tr></thead>
                    <tbody>
                    @foreach ($logs as $log)
                        <tr>
                            <td class="small text-nowrap">{{ $log->created_at?->format('d M Y, H:i:s') }}</td>
                            <td class="small">{{ $log->user?->name ?? 'System' }}</td>
                            <td>
                                <span class="badge text-bg-light border text-dark">{{ $log->module ?? 'system' }}</span>
                                <span class="badge text-bg-primary-subtle text-primary">{{ $log->event }}</span>
                            </td>
                            <td class="small">{{ $log->description }}</td>
                            <td class="small font-monospace">{{ $log->ip_address }}</td>
                            <td>
                                @if ($log->old_values || $log->new_values)
                                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#auditModal{{ $log->id }}">Diff</button>
                                    <div class="modal fade" id="auditModal{{ $log->id }}" tabindex="-1" aria-hidden="true">
                                        <div class="modal-dialog modal-lg modal-dialog-scrollable">
                                            <div class="modal-content">
                                                <div class="modal-header">
                                                    <h6 class="modal-title">Audit Payload #{{ $log->id }} ({{ $log->event }})</h6>
                                                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                </div>
                                                <div class="modal-body small">
                                                    <div class="row g-3">
                                                        <div class="col-md-6">
                                                            <div class="fw-bold mb-1">Old Values</div>
                                                            <pre class="bg-light p-2 border rounded mb-0">{{ json_encode($log->old_values, JSON_PRETTY_PRINT) }}</pre>
                                                        </div>
                                                        <div class="col-md-6">
                                                            <div class="fw-bold mb-1">New Values</div>
                                                            <pre class="bg-light p-2 border rounded mb-0">{{ json_encode($log->new_values, JSON_PRETTY_PRINT) }}</pre>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                @else
                                    <span class="text-muted small">—</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="p-3 border-top">{{ $logs->links() }}</div>
        @endif
    </div>
@endsection
