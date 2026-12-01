@extends('layouts.app')

@section('title', 'Locations & Delivery Zones')
@section('page_title', 'Locations & Delivery Zones')
@section('page_subtitle', 'Manage Divisions, Districts, Upazilas, Delivery Zones, and mapped Areas.')

@section('breadcrumbs')
    <li class="breadcrumb-item active">Locations &amp; Zones</li>
@endsection

@section('content')
    <div class="row g-3 mb-4">
        <div class="col-md-3"><div class="kpi-card"><div class="kpi-label">Divisions</div><div class="kpi-value mt-1">{{ $divisions->count() }}</div></div></div>
        <div class="col-md-3"><div class="kpi-card"><div class="kpi-label">Districts</div><div class="kpi-value mt-1">{{ $districts->count() }}</div></div></div>
        <div class="col-md-3"><div class="kpi-card"><div class="kpi-label">Upazilas / Thanas</div><div class="kpi-value mt-1">{{ $upazilas->count() }}</div></div></div>
        <div class="col-md-3"><div class="kpi-card"><div class="kpi-label">Delivery Zones</div><div class="kpi-value mt-1">{{ $zones->count() }}</div></div></div>
    </div>

    <div class="row g-4 mb-4">
        <div class="col-lg-7">
            <div class="erp-card overflow-hidden h-100">
                <div class="p-3 border-bottom"><h6 class="fw-bold mb-0">Delivery Zones &amp; Base Rates</h6></div>
                <div class="table-responsive">
                    <table class="table table-hover table-sm mb-0">
                        <thead><tr><th>Zone</th><th>Type</th><th>Default Branch</th><th>Base 1 KG</th><th>Extra KG</th><th>Areas</th><th></th></tr></thead>
                        <tbody>
                        @forelse ($zones as $zone)
                            <tr>
                                <td>
                                    <div class="fw-semibold">{{ $zone->name }}</div>
                                    <div class="small text-muted font-monospace">{{ $zone->code }}</div>
                                </td>
                                <td><span class="badge text-bg-light border text-dark">{{ \App\Modules\Location\Models\DeliveryZone::TYPES[$zone->zone_type] ?? $zone->zone_type }}</span></td>
                                <td class="small">{{ $zone->defaultBranch?->name ?? 'Any' }}</td>
                                <td class="small fw-semibold">{{ config('erp.currency_symbol') }} {{ number_format((float) $zone->base_charge_1kg, 2) }}</td>
                                <td class="small">{{ config('erp.currency_symbol') }} {{ number_format((float) $zone->extra_kg_charge, 2) }}</td>
                                <td class="small">{{ $zone->areas_count }}</td>
                                <td class="text-end">
                                    @can('locations.delete')
                                        <form action="{{ route('locations.zones.destroy', $zone) }}" method="POST" class="d-inline">
                                            @csrf @method('DELETE')
                                            <button type="button" class="btn btn-sm btn-outline-danger" data-confirm="Archive delivery zone {{ $zone->name }}?">Del</button>
                                        </form>
                                    @endcan
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-center text-muted py-3">No delivery zones configured.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            @can('locations.create')
                <div class="erp-card p-3 mb-3">
                    <h6 class="fw-bold mb-3">Add Delivery Zone</h6>
                    <form action="{{ route('locations.zones.store') }}" method="POST" data-loading>
                        @csrf
                        <div class="row g-2">
                            <div class="col-md-7">
                                <input type="text" name="name" class="form-control form-control-sm" placeholder="Zone Name (e.g. Dhaka Metro)" required>
                            </div>
                            <div class="col-md-5">
                                <input type="text" name="code" class="form-control form-control-sm font-monospace" placeholder="Code (DHK-IN)" required>
                            </div>
                            <div class="col-md-6">
                                <select name="zone_type" class="form-select form-select-sm" required>
                                    @foreach (\App\Modules\Location\Models\DeliveryZone::TYPES as $key => $label)
                                        <option value="{{ $key }}">{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-6">
                                <select name="default_branch_id" class="form-select form-select-sm">
                                    <option value="">Default Branch (Optional)</option>
                                    @foreach ($branches as $br)
                                        <option value="{{ $br->id }}">{{ $br->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-4">
                                <input type="number" step="0.01" name="base_charge_1kg" class="form-control form-control-sm" placeholder="Base 1KG" value="60.00" required>
                            </div>
                            <div class="col-md-4">
                                <input type="number" step="0.01" name="extra_kg_charge" class="form-control form-control-sm" placeholder="Extra KG" value="15.00" required>
                            </div>
                            <div class="col-md-4">
                                <select name="status" class="form-select form-select-sm">
                                    <option value="active">Active</option>
                                    <option value="inactive">Inactive</option>
                                </select>
                            </div>
                            <div class="col-12 mt-2">
                                <button type="submit" class="btn btn-sm btn-primary">Create Zone</button>
                            </div>
                        </div>
                    </form>
                </div>

                <div class="erp-card p-3">
                    <h6 class="fw-bold mb-3">Add Delivery Area</h6>
                    <form action="{{ route('locations.areas.store') }}" method="POST" data-loading>
                        @csrf
                        <div class="row g-2">
                            <div class="col-md-6">
                                <select name="upazila_id" class="form-select form-select-sm" required>
                                    <option value="">Select Upazila / Thana *</option>
                                    @foreach ($upazilas as $up)
                                        <option value="{{ $up->id }}">{{ $up->name }} ({{ $up->district?->name }})</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-6">
                                <input type="text" name="name" class="form-control form-control-sm" placeholder="Area Name (e.g. Banani)" required>
                            </div>
                            <div class="col-md-4">
                                <select name="delivery_zone_id" class="form-select form-select-sm">
                                    <option value="">Select Zone</option>
                                    @foreach ($zones as $z)
                                        <option value="{{ $z->id }}">{{ $z->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-4">
                                <select name="branch_id" class="form-select form-select-sm">
                                    <option value="">Serving Branch</option>
                                    @foreach ($branches as $br)
                                        <option value="{{ $br->id }}">{{ $br->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-4">
                                <input type="text" name="postal_code" class="form-control form-control-sm" placeholder="Post Code">
                            </div>
                            <div class="col-6">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="is_remote" id="areaRemote" value="1">
                                    <label class="form-check-label small" for="areaRemote">Remote Area Surcharge</label>
                                </div>
                            </div>
                            <div class="col-6 text-end">
                                <input type="hidden" name="status" value="active">
                                <button type="submit" class="btn btn-sm btn-primary">Add Area</button>
                            </div>
                        </div>
                    </form>
                </div>
            @endcan
        </div>
    </div>

    <div class="erp-card overflow-hidden">
        <div class="p-3 border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2">
            <h6 class="fw-bold mb-0">Delivery Areas Coverage</h6>
            <form method="GET" action="{{ route('locations.index') }}" class="d-flex gap-2">
                <select name="district_id" class="form-select form-select-sm">
                    <option value="">All Districts</option>
                    @foreach ($districts as $dist)
                        <option value="{{ $dist->id }}" @selected((int) request('district_id') === (int) $dist->id)>{{ $dist->name }}</option>
                    @endforeach
                </select>
                <input type="text" name="search" value="{{ request('search') }}" class="form-control form-control-sm" placeholder="Search area or postcode">
                <button type="submit" class="btn btn-sm btn-primary">Filter</button>
            </form>
        </div>
        <div class="table-responsive">
            <table class="table table-hover table-sm mb-0">
                <thead><tr><th>Area</th><th>Upazila / District</th><th>Zone</th><th>Serving Branch</th><th>Remote</th><th>Status</th></tr></thead>
                <tbody>
                @forelse ($areas as $area)
                    <tr>
                        <td><span class="fw-semibold">{{ $area->name }}</span> @if($area->postal_code)<span class="small text-muted">({{ $area->postal_code }})</span>@endif</td>
                        <td class="small">{{ $area->upazila?->name }}, {{ $area->upazila?->district?->name }}</td>
                        <td><span class="badge text-bg-light border text-dark">{{ $area->deliveryZone?->name ?? 'Default' }}</span></td>
                        <td class="small">{{ $area->branch?->name ?? 'Unmapped' }}</td>
                        <td>{!! $area->is_remote ? '<span class="badge text-bg-warning">Remote</span>' : '<span class="text-muted small">Standard</span>' !!}</td>
                        <td><span class="badge {{ $area->status === 'active' ? 'text-bg-success' : 'text-bg-secondary' }}">{{ ucfirst($area->status) }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-muted py-3">No areas found.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-3 border-top">{{ $areas->links() }}</div>
    </div>
@endsection
