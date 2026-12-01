@extends('layouts.app')

@section('title', 'Pickup Management')
@section('page_title', auth()->user()->hasRole('Pickup Agent') ? 'My Assigned Pickups' : 'Pickup Requests & Dispatch')
@section('page_subtitle', 'Merchant pickup requests, approvals, agent route assignments, OTP collection & origin receiving.')

@section('breadcrumbs')
    <li class="breadcrumb-item active">Pickups</li>
@endsection

@section('page_actions')
    @can('create', \App\Modules\Pickup\Models\PickupRequest::class)
        <a href="{{ route('pickups.create') }}" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg me-1"></i>New Pickup Request</a>
    @endcan
@endsection

@section('content')
    <div class="erp-card p-3 mb-3">
        <form method="GET" action="{{ route('pickups.index') }}" class="row g-2 align-items-center">
            <div class="col-md-4">
                <input type="text" name="search" value="{{ request('search') }}" class="form-control form-control-sm" placeholder="Request #, phone, pickup area...">
            </div>
            <div class="col-md-3">
                <select name="status" class="form-select form-select-sm">
                    <option value="">All Statuses</option>
                    @foreach (\App\Modules\Pickup\Models\PickupRequest::STATUSES as $k => $lbl)
                        <option value="{{ $k }}" @selected(request('status') === $k)>{{ $lbl }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-sm btn-primary">Filter</button>
                <a href="{{ route('pickups.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>

    <div class="erp-card overflow-hidden">
        @if ($pickups->isEmpty())
            <x-empty-state icon="bi-truck-flatbed" title="No pickup requests found" />
        @else
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead><tr><th>Request #</th><th>Merchant</th><th>Pickup Area / Date</th><th>Est. / Actual</th><th>Assigned Agent</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
                    <tbody>
                    @foreach ($pickups as $pkp)
                        <tr>
                            <td><a href="{{ route('pickups.show', $pkp) }}" class="fw-bold font-monospace text-decoration-none">{{ $pkp->request_number }}</a></td>
                            <td class="small">
                                <div class="fw-semibold">{{ $pkp->merchant?->business_name }}</div>
                                <div class="text-muted">{{ $pkp->contact_phone }}</div>
                            </td>
                            <td class="small">
                                <div>{{ $pkp->pickup_area ?? $pkp->branch?->name }}</div>
                                <div class="text-muted">{{ $pkp->scheduled_date?->format('d M Y') }} {{ $pkp->scheduled_time_slot }}</div>
                            </td>
                            <td class="small">{{ $pkp->estimated_parcel_count }} / <strong>{{ $pkp->actual_parcel_count ?? '—' }}</strong></td>
                            <td class="small">{{ $pkp->activeAssignment?->agent?->name ?? 'Unassigned' }}</td>
                            <td><span class="badge text-bg-light border text-dark">{{ \App\Modules\Pickup\Models\PickupRequest::STATUSES[$pkp->status] ?? $pkp->status }}</span></td>
                            <td class="text-end">
                                <a href="{{ route('pickups.show', $pkp) }}" class="btn btn-sm btn-outline-primary">Manage</a>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="p-3 border-top">{{ $pickups->links() }}</div>
        @endif
    </div>
@endsection
