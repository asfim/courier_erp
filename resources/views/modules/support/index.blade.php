@extends('layouts.app')

@section('title', 'Support Helpdesk')
@section('page_title', 'Customer & Merchant Support Helpdesk')
@section('page_subtitle', 'Track parcel issues, COD inquiries, and SLA response targets.')

@section('breadcrumbs')
    <li class="breadcrumb-item active">Support Helpdesk</li>
@endsection

@section('page_actions')
    @can('create', \App\Modules\Support\Models\SupportTicket::class)
        <a href="{{ route('support.create') }}" class="btn btn-sm btn-primary">
            <i class="bi bi-plus-lg me-1"></i>Open Support Ticket
        </a>
    @endcan
@endsection

@section('content')
    <div class="row g-3 mb-4">
        <div class="col-4">
            <div class="kpi-card">
                <div class="kpi-label">Active / Open</div>
                <div class="kpi-value mt-1 text-primary">{{ $stats['open'] }}</div>
            </div>
        </div>
        <div class="col-4">
            <div class="kpi-card">
                <div class="kpi-label">Resolved / Closed</div>
                <div class="kpi-value mt-1 text-success">{{ $stats['resolved'] }}</div>
            </div>
        </div>
        <div class="col-4">
            <div class="kpi-card">
                <div class="kpi-label">SLA Breached</div>
                <div class="kpi-value mt-1 {{ $stats['breached'] > 0 ? 'text-danger' : 'text-muted' }}">{{ $stats['breached'] }}</div>
            </div>
        </div>
    </div>

    <div class="erp-card p-3 mb-3">
        <form method="GET" action="{{ route('support.index') }}" class="row g-2 align-items-center">
            <div class="col-md-4">
                <select name="status" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="">All Statuses</option>
                    @foreach (\App\Modules\Support\Models\SupportTicket::STATUSES as $k => $lbl)
                        <option value="{{ $k }}" @selected($status === $k)>{{ $lbl }}</option>
                    @endforeach
                </select>
            </div>
            @if ($status !== '')
                <div class="col-auto">
                    <a href="{{ route('support.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
                </div>
            @endif
        </form>
    </div>

    <div class="erp-card overflow-hidden">
        <div class="table-responsive">
            <table class="table table-sm table-hover align-middle mb-0 small">
                <thead class="table-light">
                    <tr>
                        <th>Ticket #</th>
                        <th>Subject &amp; Category</th>
                        <th>Parcel / Merchant</th>
                        <th>Priority</th>
                        <th>Assignee</th>
                        <th>SLA Target</th>
                        <th>Status</th>
                        <th class="text-end">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($tickets as $ticket)
                        @php($isBreached = ! in_array($ticket->status, ['resolved', 'closed'], true) && $ticket->sla_due_at?->isPast())
                        <tr>
                            <td class="font-monospace fw-bold">{{ $ticket->ticket_number }}</td>
                            <td>
                                <div class="fw-semibold">{{ $ticket->subject }}</div>
                                <div class="text-muted">{{ \App\Modules\Support\Models\SupportTicket::CATEGORIES[$ticket->category] ?? $ticket->category }}</div>
                            </td>
                            <td>
                                @if ($ticket->parcel)
                                    <span class="font-monospace">{{ $ticket->parcel->tracking_number }}</span>
                                @else
                                    <span class="text-muted">General</span>
                                @endif
                                @if ($ticket->merchant)
                                    <div class="text-muted">{{ $ticket->merchant->business_name }}</div>
                                @endif
                            </td>
                            <td>
                                @php($prioBadge = match ($ticket->priority) { 'urgent' => 'text-bg-danger', 'high' => 'text-bg-warning', 'medium' => 'text-bg-info', default => 'text-bg-secondary' })
                                <span class="badge {{ $prioBadge }}">{{ ucfirst($ticket->priority) }}</span>
                            </td>
                            <td>{{ $ticket->assignee?->name ?? 'Unassigned' }}</td>
                            <td>
                                <div>{{ $ticket->sla_due_at?->format('d M Y, h:i A') }}</div>
                                @if ($isBreached)
                                    <span class="badge text-bg-danger">SLA Breached</span>
                                @endif
                            </td>
                            <td><span class="badge text-bg-light border">{{ \App\Modules\Support\Models\SupportTicket::STATUSES[$ticket->status] ?? $ticket->status }}</span></td>
                            <td class="text-end">
                                <a href="{{ route('support.show', $ticket) }}" class="btn btn-sm btn-outline-primary">Open</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-center py-4 text-muted">No support tickets found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($tickets->hasPages())
            <div class="p-3 border-top">{{ $tickets->links() }}</div>
        @endif
    </div>
@endsection
