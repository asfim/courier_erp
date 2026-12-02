@extends('layouts.app')

@section('title', 'Vehicle & Fleet Management')
@section('page_title', 'Vehicle & Fleet Operations')
@section('page_subtitle', 'Track company vehicles, assigned drivers, inter-branch trips, fuel costs, maintenance, and document expiry.')

@section('breadcrumbs')
    <li class="breadcrumb-item active">Fleet &amp; Vehicles</li>
@endsection

@section('content')
    <div class="row g-3 mb-4">
        <div class="col-6 col-md-3"><div class="kpi-card"><div class="kpi-label">Total Vehicles</div><div class="kpi-value mt-1">{{ $vehicles->count() }}</div></div></div>
        <div class="col-6 col-md-3"><div class="kpi-card"><div class="kpi-label">Active Fleet</div><div class="kpi-value mt-1 text-success">{{ $vehicles->where('status', 'active')->count() }}</div></div></div>
        <div class="col-6 col-md-3"><div class="kpi-card"><div class="kpi-label">Active Trips</div><div class="kpi-value mt-1 text-primary">{{ $activeTrips->count() }}</div></div></div>
        <div class="col-6 col-md-3"><div class="kpi-card"><div class="kpi-label">Docs Expiring (30d)</div><div class="kpi-value mt-1 {{ $expiringCount > 0 ? 'text-danger' : 'text-muted' }}">{{ $expiringCount }}</div></div></div>
    </div>

    @can('create', \App\Modules\Fleet\Models\Vehicle::class)
        <div class="erp-card p-4 mb-4">
            <h6 class="fw-bold mb-3">Register Vehicle</h6>
            <form method="POST" action="{{ route('fleet.vehicles.store') }}" class="row g-2 align-items-end">
                @csrf
                <div class="col-6 col-md-2"><label class="form-label small fw-semibold mb-1">Reg No *</label><input type="text" name="registration_number" class="form-control form-control-sm text-uppercase" placeholder="DHK-METRO-1122" required></div>
                <div class="col-6 col-md-2">
                    <label class="form-label small fw-semibold mb-1">Type *</label>
                    <select name="vehicle_type" class="form-select form-select-sm" required>
                        @foreach (\App\Modules\Fleet\Models\Vehicle::TYPES as $k => $lbl)<option value="{{ $k }}">{{ $lbl }}</option>@endforeach
                    </select>
                </div>
                <div class="col-6 col-md-2"><label class="form-label small fw-semibold mb-1">Model</label><input type="text" name="brand_model" class="form-control form-control-sm" placeholder="Toyota HiAce"></div>
                <div class="col-6 col-md-2">
                    <label class="form-label small fw-semibold mb-1">Assigned Driver</label>
                    <select name="assigned_driver_id" class="form-select form-select-sm">
                        <option value="">Unassigned</option>
                        @foreach ($drivers as $d)<option value="{{ $d->id }}">{{ $d->full_name }}</option>@endforeach
                    </select>
                </div>
                <div class="col-6 col-md-2"><label class="form-label small fw-semibold mb-1">Insurance Expiry</label><input type="date" name="insurance_expiry_date" class="form-control form-control-sm"></div>
                <div class="col-6 col-md-2"><button type="submit" class="btn btn-sm btn-primary w-100">Add Vehicle</button></div>
            </form>
        </div>
    @endcan

    <div class="erp-card overflow-hidden">
        <div class="table-responsive">
            <table class="table table-sm table-hover align-middle mb-0 small">
                <thead class="table-light"><tr><th>Registration #</th><th>Type &amp; Model</th><th>Driver / Branch</th><th class="text-end">Odometer</th><th>Compliance</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
                <tbody>
                    @forelse ($vehicles as $v)
                        <tr>
                            <td class="font-monospace fw-bold">{{ $v->registration_number }}</td>
                            <td>{{ \App\Modules\Fleet\Models\Vehicle::TYPES[$v->vehicle_type] ?? $v->vehicle_type }} <div class="text-muted">{{ $v->brand_model }}</div></td>
                            <td>{{ $v->assignedDriver?->full_name ?? 'Unassigned' }} <div class="text-muted">{{ $v->branch?->name ?? 'Central' }}</div></td>
                            <td class="text-end font-monospace">{{ number_format($v->current_odometer) }} km</td>
                            <td>
                                @if ($v->isDocumentExpiringSoon(30))
                                    <span class="badge text-bg-danger">Renewal Alert</span>
                                @else
                                    <span class="badge text-bg-light border">OK</span>
                                @endif
                            </td>
                            <td><span class="badge {{ $v->status === 'active' ? 'text-bg-success' : 'text-bg-warning' }}">{{ ucfirst($v->status) }}</span></td>
                            <td class="text-end"><a href="{{ route('fleet.show', $v) }}" class="btn btn-sm btn-outline-primary">Trips / Fuel / Service</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center py-4 text-muted">No vehicles registered yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
