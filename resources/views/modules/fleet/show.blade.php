@extends('layouts.app')

@section('title', 'Vehicle '.$vehicle->registration_number)
@section('page_title', $vehicle->registration_number)
@section('page_subtitle', (\App\Modules\Fleet\Models\Vehicle::TYPES[$vehicle->vehicle_type] ?? $vehicle->vehicle_type).' • Odometer: '.number_format($vehicle->current_odometer).' km')

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('fleet.index') }}">Fleet</a></li>
    <li class="breadcrumb-item active">{{ $vehicle->registration_number }}</li>
@endsection

@section('content')
    @php $sym = config('erp.currency_symbol', '৳'); @endphp

    <div class="row g-4">
        <div class="col-lg-5">
            @can('update', $vehicle)
                <div class="erp-card p-4 mb-3">
                    <h6 class="fw-bold text-primary mb-3">Dispatch New Trip</h6>
                    <form method="POST" action="{{ route('fleet.trips.store', $vehicle) }}" class="row g-2">
                        @csrf
                        <div class="col-6">
                            <label class="form-label small fw-semibold mb-1">Origin Branch</label>
                            <select name="origin_branch_id" class="form-select form-select-sm">@foreach ($branches as $br)<option value="{{ $br->id }}">{{ $br->name }}</option>@endforeach</select>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold mb-1">Dest Branch</label>
                            <select name="destination_branch_id" class="form-select form-select-sm">@foreach ($branches as $br)<option value="{{ $br->id }}">{{ $br->name }}</option>@endforeach</select>
                        </div>
                        <div class="col-6"><label class="form-label small fw-semibold mb-1">Date</label><input type="date" name="trip_date" value="{{ now()->toDateString() }}" class="form-control form-control-sm" required></div>
                        <div class="col-6"><label class="form-label small fw-semibold mb-1">Start Odo (km)</label><input type="number" name="start_odometer" value="{{ $vehicle->current_odometer }}" class="form-control form-control-sm"></div>
                        <div class="col-12"><button type="submit" class="btn btn-sm btn-primary w-100">Start Trip</button></div>
                    </form>
                </div>

                <div class="erp-card p-4 mb-3">
                    <h6 class="fw-bold text-success mb-3">Log Fuel (Auto-Posts GL Expense)</h6>
                    <form method="POST" action="{{ route('fleet.fuel.store', $vehicle) }}" class="row g-2">
                        @csrf
                        <div class="col-6"><label class="form-label small fw-semibold mb-1">Date</label><input type="date" name="fuel_date" value="{{ now()->toDateString() }}" class="form-control form-control-sm" required></div>
                        <div class="col-6"><label class="form-label small fw-semibold mb-1">Odometer</label><input type="number" name="odometer_km" value="{{ $vehicle->current_odometer }}" class="form-control form-control-sm"></div>
                        <div class="col-6"><label class="form-label small fw-semibold mb-1">Liters *</label><input type="number" step="0.01" min="0.1" name="liters" class="form-control form-control-sm" required></div>
                        <div class="col-6"><label class="form-label small fw-semibold mb-1">Cost / Liter *</label><input type="number" step="0.01" min="0.01" name="cost_per_liter" class="form-control form-control-sm" required></div>
                        <div class="col-12"><button type="submit" class="btn btn-sm btn-success w-100">Log Refueling</button></div>
                    </form>
                </div>

                <div class="erp-card p-4">
                    <h6 class="fw-bold text-warning-emphasis mb-3">Maintenance / Accident Report</h6>
                    <form method="POST" action="{{ route('fleet.maintenance.store', $vehicle) }}" class="row g-2">
                        @csrf
                        <div class="col-6">
                            <select name="record_type" class="form-select form-select-sm"><option value="maintenance">Maintenance</option><option value="accident">Accident Incident</option></select>
                        </div>
                        <div class="col-6"><input type="date" name="service_date" value="{{ now()->toDateString() }}" class="form-control form-control-sm" required></div>
                        <div class="col-8"><input type="text" name="title" class="form-control form-control-sm" placeholder="Service / incident description" required></div>
                        <div class="col-4"><input type="number" step="0.01" min="0" name="cost" value="0" class="form-control form-control-sm" placeholder="Cost"></div>
                        <input type="hidden" name="status" value="completed">
                        <div class="col-12"><button type="submit" class="btn btn-sm btn-outline-warning w-100">Save Record</button></div>
                    </form>
                </div>
            @endcan
        </div>

        <div class="col-lg-7">
            <div class="erp-card overflow-hidden mb-4">
                <div class="p-3 border-bottom"><h6 class="fw-bold mb-0">Trips ({{ $vehicle->trips->count() }})</h6></div>
                <table class="table table-sm mb-0 small">
                    <thead class="table-light"><tr><th>Trip #</th><th>Route</th><th>Odometer</th><th>Status</th><th class="text-end">Action</th></tr></thead>
                    <tbody>
                        @foreach ($vehicle->trips as $t)
                            <tr>
                                <td class="font-monospace">{{ $t->trip_number }}</td>
                                <td>{{ $t->originBranch?->name }} &rarr; {{ $t->destinationBranch?->name }}</td>
                                <td>{{ $t->start_odometer }} &ndash; {{ $t->end_odometer ?? '...' }} ({{ $t->distance_km }} km)</td>
                                <td><span class="badge text-bg-secondary">{{ ucfirst(str_replace('_', ' ', $t->status)) }}</span></td>
                                <td class="text-end">
                                    @if ($t->status !== 'completed')
                                        <form method="POST" action="{{ route('fleet.trips.complete', $t) }}" class="d-inline-flex gap-1">
                                            @csrf
                                            <input type="number" name="end_odometer" min="{{ $t->start_odometer }}" value="{{ $t->start_odometer + 50 }}" class="form-control form-control-sm" style="width: 90px;" required>
                                            <button type="submit" class="btn btn-sm btn-success py-0 px-2">Complete</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="erp-card overflow-hidden">
                <div class="p-3 border-bottom"><h6 class="fw-bold mb-0">Fuel &amp; Maintenance Expenses</h6></div>
                <table class="table table-sm mb-0 small">
                    <thead class="table-light"><tr><th>Date</th><th>Details</th><th class="text-end">Cost</th><th>GL Expense #</th></tr></thead>
                    <tbody>
                        @foreach ($vehicle->fuelLogs as $fl)
                            <tr><td>{{ $fl->fuel_date->format('d M Y') }}</td><td>Fuel: {{ $fl->liters }}L @ {{ $fl->cost_per_liter }}</td><td class="text-end">{{ $sym }} {{ $fl->total_cost }}</td><td class="font-monospace">{{ $fl->expense?->expense_number ?? '—' }}</td></tr>
                        @endforeach
                        @foreach ($vehicle->maintenances as $m)
                            <tr><td>{{ $m->service_date->format('d M Y') }}</td><td>{{ ucfirst($m->record_type) }}: {{ $m->title }}</td><td class="text-end">{{ $sym }} {{ $m->cost }}</td><td class="font-monospace">{{ $m->expense?->expense_number ?? '—' }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
