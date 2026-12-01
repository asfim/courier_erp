@extends('layouts.app')

@section('title', 'Create Transfer')
@section('page_title', 'Create Inter-Branch / Hub Transfer')

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('transfers.index') }}">Transfers</a></li>
    <li class="breadcrumb-item active">Create</li>
@endsection

@section('content')
    <div class="erp-card p-4">
        <form action="{{ route('transfers.store') }}" method="POST" data-loading>
            @csrf
            <input type="hidden" name="company_id" value="{{ $companyId }}">
            <div class="row g-3 mb-4">
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Transfer Type *</label>
                    <select name="transfer_type" class="form-select" required>
                        @foreach (\App\Modules\Hub\Models\ParcelTransfer::TYPES as $k => $lbl)
                            <option value="{{ $k }}">{{ $lbl }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Origin Branch</label>
                    <select name="from_branch_id" class="form-select">
                        <option value="">None</option>
                        @foreach ($branches as $br)
                            <option value="{{ $br->id }}">{{ $br->name }} ({{ $br->code }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Origin Hub</label>
                    <select name="from_hub_id" class="form-select">
                        <option value="">None</option>
                        @foreach ($hubs as $h)
                            <option value="{{ $h->id }}">{{ $h->name }} ({{ $h->code }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Destination Hub</label>
                    <select name="to_hub_id" class="form-select">
                        <option value="">None</option>
                        @foreach ($hubs as $h)
                            <option value="{{ $h->id }}">{{ $h->name }} ({{ $h->code }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Destination Branch</label>
                    <select name="to_branch_id" class="form-select">
                        <option value="">None</option>
                        @foreach ($branches as $br)
                            <option value="{{ $br->id }}">{{ $br->name }} ({{ $br->code }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Vehicle Number</label>
                    <input type="text" name="vehicle_number" class="form-control" placeholder="DHK-METRO-T-1122">
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Driver Name</label>
                    <input type="text" name="driver_name" class="form-control">
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Driver Phone</label>
                    <input type="text" name="driver_phone" class="form-control">
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Notes</label>
                    <input type="text" name="notes" class="form-control">
                </div>
            </div>

            <h6 class="fw-bold mb-2">Select Parcels to Add to Transfer *</h6>
            <div class="table-responsive border rounded mb-4" style="max-height: 300px; overflow-y: auto;">
                <table class="table table-sm table-hover mb-0">
                    <thead><tr><th style="width: 40px;"></th><th>Tracking #</th><th>Origin &rarr; Dest</th><th>Weight</th><th>Status</th></tr></thead>
                    <tbody>
                    @forelse ($parcels as $p)
                        <tr>
                            <td><input class="form-check-input" type="checkbox" name="parcel_ids[]" value="{{ $p->id }}"></td>
                            <td class="font-monospace small fw-semibold">{{ $p->tracking_number }}</td>
                            <td class="small">{{ $p->originBranch?->code }} &rarr; {{ $p->destinationBranch?->code }}</td>
                            <td class="small">{{ $p->weight_kg }} KG</td>
                            <td><span class="badge text-bg-light border text-dark">{{ $p->current_status }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-muted py-3">No parcels in Received/Sorted state ready for transfer.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>

            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-primary">Create Transfer Request</button>
                <a href="{{ route('transfers.index') }}" class="btn btn-outline-secondary">Cancel</a>
            </div>
        </form>
    </div>
@endsection
