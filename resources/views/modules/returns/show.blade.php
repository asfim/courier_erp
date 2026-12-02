@extends('layouts.app')

@section('title', 'Return '.$returnRequest->return_number)
@section('page_title', 'Return '.$returnRequest->return_number)
@section('page_subtitle', 'Parcel: '.($returnRequest->parcel?->tracking_number ?? 'N/A').' • Status: '.(\App\Modules\ReturnExchange\Models\ReturnRequest::STATUSES[$returnRequest->status] ?? $returnRequest->status))

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('returns.index') }}">Returns &amp; Exchanges</a></li>
    <li class="breadcrumb-item active">{{ $returnRequest->return_number }}</li>
@endsection

@section('page_actions')
    <a href="{{ route('returns.index') }}" class="btn btn-outline-secondary btn-sm">Back to List</a>
@endsection

@section('content')
    @php $sym = config('erp.currency_symbol', '৳'); @endphp

    <div class="row g-4">
        <div class="col-lg-6">
            <div class="erp-card p-4 mb-4">
                <h6 class="fw-bold mb-3">Return Summary</h6>
                <dl class="row small mb-0">
                    <dt class="col-5 text-muted">Return Number</dt>
                    <dd class="col-7 font-monospace fw-semibold">{{ $returnRequest->return_number }}</dd>
                    <dt class="col-5 text-muted">Original Parcel</dt>
                    <dd class="col-7">
                        @if ($returnRequest->parcel)
                            <a href="{{ route('parcels.show', $returnRequest->parcel) }}" class="font-monospace fw-semibold text-decoration-none">{{ $returnRequest->parcel->tracking_number }}</a>
                            <span class="badge text-bg-light border ms-1">{{ $returnRequest->parcel->current_status }}</span>
                        @endif
                    </dd>
                    <dt class="col-5 text-muted">Merchant</dt>
                    <dd class="col-7">{{ $returnRequest->merchant?->business_name ?? 'Direct' }}</dd>
                    <dt class="col-5 text-muted">Branch</dt>
                    <dd class="col-7">{{ $returnRequest->branch?->name ?? '—' }}</dd>
                    <dt class="col-5 text-muted">Return Type</dt>
                    <dd class="col-7">{{ \App\Modules\ReturnExchange\Models\ReturnRequest::TYPES[$returnRequest->return_type] ?? $returnRequest->return_type }}</dd>
                    <dt class="col-5 text-muted">Reason</dt>
                    <dd class="col-7">{{ \App\Modules\ReturnExchange\Models\ReturnRequest::REASONS[$returnRequest->reason_code] ?? $returnRequest->reason_code }} @if($returnRequest->reason_details) &mdash; {{ $returnRequest->reason_details }} @endif</dd>
                    <dt class="col-5 text-muted">Return Fee</dt>
                    <dd class="col-7 fw-semibold">
                        {{ $sym }} {{ number_format((float) $returnRequest->return_charge, 2) }}
                        @if ($returnRequest->charge_charged_to_wallet)
                            <span class="badge text-bg-success ms-1">Debited from Merchant Wallet</span>
                        @endif
                    </dd>
                    <dt class="col-5 text-muted">Assigned Agent</dt>
                    <dd class="col-7">{{ $returnRequest->assignedAgent?->name ?? 'Not assigned' }}</dd>
                    <dt class="col-5 text-muted">Rejection Reason</dt>
                    <dd class="col-7 mb-0 text-danger">{{ $returnRequest->rejection_reason ?: '—' }}</dd>
                </dl>
            </div>
        </div>

        <div class="col-lg-6">
            @if ($returnRequest->status === 'requested')
                @can('approve', $returnRequest)
                    <div class="erp-card p-4 mb-3 border-success">
                        <h6 class="fw-bold text-success mb-3">Approve Return Request</h6>
                        <form method="POST" action="{{ route('returns.approve', $returnRequest) }}">
                            @csrf
                            <div class="row g-2 mb-3">
                                <div class="col-md-6">
                                    <label class="form-label small fw-semibold">Assign Reverse Agent</label>
                                    <select name="assigned_agent_id" class="form-select form-select-sm">
                                        <option value="">-- Optional Agent --</option>
                                        @foreach ($agents as $ag)
                                            <option value="{{ $ag->id }}">{{ $ag->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small fw-semibold">Return Fee ({{ $sym }})</label>
                                    <input type="number" step="0.01" min="0" name="return_charge" value="{{ $returnRequest->return_charge }}" class="form-control form-control-sm">
                                </div>
                            </div>
                            <button type="submit" class="btn btn-sm btn-success w-100">Approve Return</button>
                        </form>
                    </div>
                @endcan

                @can('reject', $returnRequest)
                    <div class="erp-card p-4 mb-3 border-danger">
                        <h6 class="fw-bold text-danger mb-2">Reject Return Request</h6>
                        <form method="POST" action="{{ route('returns.reject', $returnRequest) }}">
                            @csrf
                            <div class="mb-2">
                                <input type="text" name="reason" class="form-control form-control-sm" placeholder="Mandatory rejection reason" required>
                            </div>
                            <button type="submit" class="btn btn-sm btn-outline-danger w-100">Reject Return</button>
                        </form>
                    </div>
                @endcan
            @endif

            @if ($returnRequest->status === 'approved')
                @can('dispatch', $returnRequest)
                    <div class="erp-card p-4 mb-3 border-primary">
                        <h6 class="fw-bold text-primary mb-2">Start Reverse Transit</h6>
                        <form method="POST" action="{{ route('returns.dispatch', $returnRequest) }}">
                            @csrf
                            <div class="mb-2"><input type="text" name="notes" class="form-control form-control-sm" placeholder="Transit dispatch note"></div>
                            <button type="submit" class="btn btn-sm btn-primary w-100">Mark Return in Transit</button>
                        </form>
                    </div>
                @endcan
            @endif

            @if (in_array($returnRequest->status, ['approved', 'in_transit'], true))
                @can('receive', $returnRequest)
                    <div class="erp-card p-4 mb-3 border-info">
                        <h6 class="fw-bold text-info-emphasis mb-2">Receive Reverse Parcel at Branch</h6>
                        <form method="POST" action="{{ route('returns.receive-branch', $returnRequest) }}">
                            @csrf
                            <div class="mb-2"><input type="text" name="notes" class="form-control form-control-sm" placeholder="Inspection / condition remark"></div>
                            <button type="submit" class="btn btn-sm btn-outline-primary w-100">Receive at Branch</button>
                        </form>
                    </div>
                @endcan
            @endif

            @if (in_array($returnRequest->status, ['approved', 'in_transit', 'returned_to_branch'], true))
                @can('receive', $returnRequest)
                    <div class="erp-card p-4 border-success">
                        <h6 class="fw-bold text-success mb-2">Complete Handover to Merchant</h6>
                        <p class="small text-muted mb-2">Marks parcel as Returned to Merchant and debits any configured return charge from merchant wallet.</p>
                        <form method="POST" action="{{ route('returns.complete', $returnRequest) }}">
                            @csrf
                            <div class="mb-2"><input type="text" name="notes" class="form-control form-control-sm" placeholder="Merchant handover acknowledgment"></div>
                            <button type="submit" class="btn btn-sm btn-success w-100">Confirm Returned to Merchant</button>
                        </form>
                    </div>
                @endcan
            @endif
        </div>
    </div>
@endsection
