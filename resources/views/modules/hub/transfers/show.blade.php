@extends('layouts.app')

@section('title', 'Transfer '.$transfer->transfer_number)
@section('page_title', $transfer->transfer_number)
@section('page_subtitle', (\App\Modules\Hub\Models\ParcelTransfer::TYPES[$transfer->transfer_type] ?? $transfer->transfer_type).' • Status: '.(\App\Modules\Hub\Models\ParcelTransfer::STATUSES[$transfer->status] ?? $transfer->status))

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('transfers.index') }}">Transfers</a></li>
    <li class="breadcrumb-item active">{{ $transfer->transfer_number }}</li>
@endsection

@section('page_actions')
    @if ($transfer->manifest)
        <a href="{{ route('transfers.manifest', $transfer) }}" target="_blank" class="btn btn-sm btn-outline-dark"><i class="bi bi-printer me-1"></i>Print Manifest ({{ $transfer->manifest->manifest_number }})</a>
    @endif
@endsection

@section('content')
    <div class="erp-card p-4 mb-4">
        <div class="row g-3 small">
            <div class="col-md-3"><span class="text-muted d-block">Origin</span><strong>{{ $transfer->fromHub?->name ?? $transfer->fromBranch?->name ?? '—' }}</strong></div>
            <div class="col-md-3"><span class="text-muted d-block">Destination</span><strong>{{ $transfer->toHub?->name ?? $transfer->toBranch?->name ?? '—' }}</strong></div>
            <div class="col-md-3"><span class="text-muted d-block">Vehicle / Driver</span><strong>{{ $transfer->vehicle_number ?? 'TBD' }} ({{ $transfer->driver_name ?? 'N/A' }})</strong></div>
            <div class="col-md-3"><span class="text-muted d-block">Verification Counts</span><strong>Exp: {{ $transfer->expected_count }} | Rcv: {{ $transfer->received_count }} | Miss: {{ $transfer->missing_count }} | Dmg: {{ $transfer->damaged_count }}</strong></div>
        </div>
    </div>

    @if (in_array($transfer->status, ['draft', 'pending_approval'], true))
        @can('approve', $transfer)
            <div class="erp-card p-4 mb-4">
                <h6 class="fw-bold mb-3">Step 1: Approve Transfer, Assign Vehicle &amp; Generate Manifest</h6>
                <form action="{{ route('transfers.approve', $transfer) }}" method="POST" class="row g-2" data-loading>
                    @csrf
                    <div class="col-md-3"><input type="text" name="vehicle_number" class="form-control form-control-sm" value="{{ $transfer->vehicle_number }}" placeholder="Vehicle Number"></div>
                    <div class="col-md-3"><input type="text" name="driver_name" class="form-control form-control-sm" value="{{ $transfer->driver_name }}" placeholder="Driver Name"></div>
                    <div class="col-md-3"><input type="text" name="driver_phone" class="form-control form-control-sm" value="{{ $transfer->driver_phone }}" placeholder="Driver Phone"></div>
                    <div class="col-md-3"><button type="submit" class="btn btn-sm btn-primary w-100">Approve &amp; Generate Manifest</button></div>
                </form>
            </div>
        @endcan
    @endif

    @if ($transfer->status === 'approved')
        @can('dispatch', $transfer)
            <div class="erp-card p-4 mb-4 border-primary">
                <div class="d-flex justify-content-between align-items-center">
                    <span class="small fw-semibold">Manifest <code>{{ $transfer->manifest?->manifest_number }}</code> generated. Ready for vehicle dispatch:</span>
                    <form action="{{ route('transfers.dispatch', $transfer) }}" method="POST">
                        @csrf
                        <button type="submit" class="btn btn-sm btn-primary">Confirm Dispatch Scan</button>
                    </form>
                </div>
            </div>
        @endcan
    @endif

    @if (in_array($transfer->status, ['dispatched', 'partially_received'], true))
        @can('receive', $transfer)
            <form action="{{ route('transfers.receive', $transfer) }}" method="POST" data-loading>
                @csrf
                <div class="erp-card overflow-hidden mb-4">
                    <div class="p-3 border-bottom d-flex justify-content-between align-items-center">
                        <h6 class="fw-bold mb-0">Destination Receiving Verification (Mandatory Per-Parcel Check)</h6>
                        <button type="submit" class="btn btn-sm btn-success">Verify &amp; Complete Receiving</button>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-sm mb-0">
                            <thead><tr><th>Tracking #</th><th>Receiver / Dest</th><th>Verification Status *</th><th>Damage / Missing Notes</th></tr></thead>
                            <tbody>
                            @foreach ($transfer->items as $item)
                                <tr>
                                    <td class="font-monospace small fw-semibold">{{ $item->parcel->tracking_number }}</td>
                                    <td class="small">{{ $item->parcel->receiver_name }} ({{ $item->parcel->destinationBranch?->code }})</td>
                                    <td>
                                        <select name="verifications[{{ $item->id }}][status]" class="form-select form-select-sm" required>
                                            <option value="received" @selected($item->receive_status === 'received')>Received (Verified OK)</option>
                                            <option value="damaged" @selected($item->receive_status === 'damaged')>Damaged</option>
                                            <option value="missing" @selected($item->receive_status === 'missing')>Missing</option>
                                        </select>
                                    </td>
                                    <td>
                                        <input type="text" name="verifications[{{ $item->id }}][notes]" value="{{ $item->damage_notes }}" class="form-control form-control-sm" placeholder="Optional discrepancy details">
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </form>
        @endcan
    @else
        <div class="erp-card overflow-hidden">
            <div class="p-3 border-bottom"><h6 class="fw-bold mb-0">Transfer Items ({{ $transfer->items->count() }})</h6></div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead><tr><th>Tracking #</th><th>Destination</th><th>Receive Verification</th><th>Notes</th></tr></thead>
                    <tbody>
                    @foreach ($transfer->items as $item)
                        <tr>
                            <td><a href="{{ route('parcels.show', $item->parcel) }}" class="font-monospace fw-semibold text-decoration-none">{{ $item->parcel->tracking_number }}</a></td>
                            <td class="small">{{ $item->parcel->destinationBranch?->name }}</td>
                            <td><span class="badge {{ $item->receive_status === 'received' ? 'text-bg-success' : ($item->receive_status === 'pending' ? 'text-bg-secondary' : 'text-bg-danger') }}">{{ strtoupper($item->receive_status) }}</span></td>
                            <td class="small text-muted">{{ $item->damage_notes ?? '—' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
@endsection
