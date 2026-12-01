@extends('layouts.app')

@section('title', 'Assign Parcels for Delivery')
@section('page_title', 'Delivery Assignment (Area-Wise & Bulk)')
@section('page_subtitle', 'Select parcels ready at branch/hub and assign them to an active Delivery Man.')

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('deliveries.index') }}">Deliveries</a></li>
    <li class="breadcrumb-item active">Assign</li>
@endsection

@section('content')
    <div class="erp-card p-3 mb-3">
        <form method="GET" action="{{ route('deliveries.assign.form') }}" class="row g-2 align-items-center">
            <div class="col-md-4">
                <select name="area_id" class="form-select form-select-sm">
                    <option value="">All Delivery Areas</option>
                    @foreach ($areas as $area)
                        <option value="{{ $area->id }}" @selected((int) request('area_id') === (int) $area->id)>{{ $area->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-sm btn-outline-primary">Filter by Area</button>
                <a href="{{ route('deliveries.assign.form') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>

    <form action="{{ route('deliveries.bulk-assign') }}" method="POST" data-loading>
        @csrf
        <div class="row g-4">
            <div class="col-lg-8">
                <div class="erp-card overflow-hidden">
                    <div class="p-3 border-bottom d-flex justify-content-between align-items-center">
                        <h6 class="fw-bold mb-0">Ready for Delivery ({{ $assignableParcels->count() }})</h6>
                        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="document.querySelectorAll('.dlv-box').forEach(c => c.checked = true)">Select All</button>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover table-sm mb-0">
                            <thead><tr><th style="width: 36px;"></th><th>Tracking #</th><th>Receiver / Area</th><th>COD</th><th>Status</th></tr></thead>
                            <tbody>
                            @forelse ($assignableParcels as $p)
                                <tr>
                                    <td><input class="form-check-input dlv-box" type="checkbox" name="parcel_ids[]" value="{{ $p->id }}"></td>
                                    <td class="font-monospace small fw-semibold">{{ $p->tracking_number }}</td>
                                    <td class="small">{{ $p->receiver_name }} ({{ $p->receiverArea?->name ?? 'Unmapped' }})</td>
                                    <td class="small">{{ config('erp.currency_symbol') }} {{ number_format((float) $p->cod_amount, 2) }}</td>
                                    <td><span class="badge text-bg-light border text-dark">{{ $p->current_status }}</span></td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="text-center text-muted py-4">No parcels awaiting delivery assignment.</td></tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="col-lg-4">
                <div class="erp-card p-4">
                    <h6 class="fw-bold mb-3">Delivery Agent &amp; Route</h6>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Delivery Man *</label>
                        <select name="delivery_agent_id" class="form-select" required>
                            <option value="">Select Rider...</option>
                            @foreach ($agentLoads as $ag)
                                <option value="{{ $ag->id }}">{{ $ag->name }} (Load: {{ $ag->active_load }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Scheduled Date *</label>
                        <input type="date" name="scheduled_date" class="form-control" value="{{ now()->toDateString() }}" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Route Name</label>
                        <input type="text" name="route_name" class="form-control" placeholder="e.g. Banani-Gulshan Zone">
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Commission per Parcel</label>
                        <input type="number" step="0.01" min="0" name="delivery_commission" class="form-control" value="25.00">
                    </div>
                    <button type="submit" class="btn btn-primary w-100">Assign &amp; Generate Delivery OTP</button>
                </div>
            </div>
        </div>
    </form>
@endsection
