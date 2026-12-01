@extends('layouts.app')

@section('title', 'Pickup '.$pickup->request_number)
@section('page_title', $pickup->request_number)
@section('page_subtitle', ($pickup->merchant?->business_name ?? '').' • Status: '.(\App\Modules\Pickup\Models\PickupRequest::STATUSES[$pickup->status] ?? $pickup->status))

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('pickups.index') }}">Pickups</a></li>
    <li class="breadcrumb-item active">{{ $pickup->request_number }}</li>
@endsection

@section('content')
    @if (session('pickup_otp_once'))
        <div class="alert alert-info shadow-sm">
            <strong>One-Time Merchant Pickup OTP:</strong> <code class="fs-5 ms-2 user-select-all">{{ session('pickup_otp_once') }}</code>
            <div class="small text-muted mt-1">Share this OTP with the merchant; the Pickup Agent must enter it upon parcel collection.</div>
        </div>
    @endif

    <div class="row g-4">
        <div class="col-lg-7">
            <div class="erp-card p-4 mb-4">
                <h6 class="fw-bold mb-3">Pickup Summary</h6>
                <dl class="row small mb-0">
                    <dt class="col-4 text-muted">Branch</dt><dd class="col-8">{{ $pickup->branch?->name }}</dd>
                    <dt class="col-4 text-muted">Contact</dt><dd class="col-8">{{ $pickup->contact_name }} ({{ $pickup->contact_phone }})</dd>
                    <dt class="col-4 text-muted">Address</dt><dd class="col-8">{{ $pickup->pickup_address }} ({{ $pickup->pickup_area ?? 'N/A' }})</dd>
                    <dt class="col-4 text-muted">Scheduled</dt><dd class="col-8">{{ $pickup->scheduled_date?->format('d M Y') }} &bull; {{ $pickup->scheduled_time_slot }}</dd>
                    <dt class="col-4 text-muted">Parcel Count</dt><dd class="col-8">Est: {{ $pickup->estimated_parcel_count }} | Verified: <strong>{{ $pickup->actual_parcel_count ?? 'Pending' }}</strong></dd>
                    <dt class="col-4 text-muted">Verified Weight</dt><dd class="col-8">{{ $pickup->verified_weight_kg ? $pickup->verified_weight_kg.' KG' : 'Pending' }}</dd>
                    <dt class="col-4 text-muted">Agent</dt><dd class="col-8">{{ $pickup->activeAssignment?->agent?->name ?? 'Unassigned' }}</dd>
                </dl>
            </div>

            @if ($pickup->status === 'pending')
                @can('approve', $pickup)
                    <div class="erp-card p-4 mb-4">
                        <h6 class="fw-bold mb-3">Approval Decision</h6>
                        <div class="d-flex flex-wrap gap-2">
                            <form action="{{ route('pickups.approve', $pickup) }}" method="POST">
                                @csrf
                                <button type="submit" class="btn btn-sm btn-success">Approve Pickup Request</button>
                            </form>
                            <form action="{{ route('pickups.reject', $pickup) }}" method="POST" class="d-flex gap-2">
                                @csrf
                                <input type="text" name="rejection_reason" class="form-control form-control-sm" placeholder="Rejection reason..." required>
                                <button type="submit" class="btn btn-sm btn-outline-danger">Reject</button>
                            </form>
                        </div>
                    </div>
                @endcan
            @endif

            @if (in_array($pickup->status, ['approved', 'assigned', 'failed'], true))
                @can('assign', $pickup)
                    <div class="erp-card p-4 mb-4">
                        <h6 class="fw-bold mb-3">Assign Pickup Agent &amp; Route</h6>
                        <form action="{{ route('pickups.assign', $pickup) }}" method="POST" class="row g-2" data-loading>
                            @csrf
                            <div class="col-md-5">
                                <select name="pickup_agent_id" class="form-select form-select-sm" required>
                                    <option value="">Select Pickup Agent...</option>
                                    @foreach ($agents as $ag)
                                        <option value="{{ $ag->id }}">{{ $ag->name }} ({{ $ag->phone }})</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-4">
                                <input type="text" name="route_name" class="form-control form-control-sm" value="{{ $pickup->pickup_route }}" placeholder="Pickup Route">
                            </div>
                            <div class="col-md-3">
                                <button type="submit" class="btn btn-sm btn-primary w-100">Assign &amp; Issue OTP</button>
                            </div>
                        </form>
                    </div>
                @endcan
            @endif

            @if (in_array($pickup->status, ['assigned', 'in_progress'], true))
                @can('collect', $pickup)
                    <div class="erp-card p-4 mb-4">
                        <h6 class="fw-bold mb-3">Complete Collection &amp; Verification</h6>
                        <form action="{{ route('pickups.complete', $pickup) }}" method="POST" enctype="multipart/form-data" class="row g-3" data-loading>
                            @csrf
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold">Merchant OTP *</label>
                                <input type="text" name="otp" class="form-control form-control-sm font-monospace" placeholder="6-digit OTP" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold">Verified Count *</label>
                                <input type="number" name="actual_parcel_count" min="1" class="form-control form-control-sm" value="{{ $pickup->estimated_parcel_count }}" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold">Verified Weight (KG) *</label>
                                <input type="number" step="0.1" min="0.1" name="verified_weight_kg" class="form-control form-control-sm" value="1.0" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold">Pickup Commission</label>
                                <input type="number" step="0.01" min="0" name="pickup_commission" class="form-control form-control-sm" value="0.00">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold">Pickup Photo</label>
                                <input type="file" name="pickup_photo" class="form-control form-control-sm" accept="image/*">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold">Merchant Signature</label>
                                <input type="file" name="merchant_signature" class="form-control form-control-sm" accept="image/*">
                            </div>
                            <div class="col-12">
                                <button type="submit" class="btn btn-sm btn-success">Verify OTP &amp; Mark Picked Up</button>
                            </div>
                        </form>
                    </div>
                @endcan
            @endif

            @if ($pickup->status === 'picked_up' && (auth()->user()->can('pickups.receive') || auth()->user()->can('parcels.receive')))
                <div class="erp-card p-4 border-success">
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="small fw-semibold">Parcels collected by agent. Confirm physical arrival at Origin Branch:</span>
                        <form action="{{ route('pickups.receive-branch', $pickup) }}" method="POST">
                            @csrf
                            <button type="submit" class="btn btn-sm btn-success">Receive at Origin Branch</button>
                        </form>
                    </div>
                </div>
            @endif
        </div>

        <div class="col-lg-5">
            <div class="erp-card p-4 mb-4">
                <h6 class="fw-bold mb-3">Linked Parcels ({{ $pickup->parcels->count() }})</h6>
                <ul class="list-group list-group-flush small">
                    @forelse ($pickup->parcels as $p)
                        <li class="list-group-item px-0 d-flex justify-content-between">
                            <a href="{{ route('parcels.show', $p) }}" class="font-monospace fw-semibold text-decoration-none">{{ $p->tracking_number }}</a>
                            <span class="badge text-bg-light border text-dark">{{ $p->current_status }}</span>
                        </li>
                    @empty
                        <li class="list-group-item px-0 text-muted">No individual parcel tracking IDs linked yet.</li>
                    @endforelse
                </ul>
            </div>

            <div class="erp-card p-4">
                <h6 class="fw-bold mb-3">Pickup Audit History</h6>
                @foreach ($pickup->histories as $h)
                    <div class="small border-bottom pb-2 mb-2">
                        <div class="d-flex justify-content-between">
                            <strong>{{ strtoupper($h->new_status) }}</strong>
                            <span class="text-muted">{{ $h->created_at?->format('d M, H:i') }}</span>
                        </div>
                        <div class="text-muted">{{ $h->remarks }} @if($h->actor) ({{ $h->actor->name }}) @endif</div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
@endsection
