@extends('layouts.app')

@section('title', 'New Pickup Request')
@section('page_title', 'Schedule Merchant Pickup Request')

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('pickups.index') }}">Pickups</a></li>
    <li class="breadcrumb-item active">Request</li>
@endsection

@section('content')
    <div class="erp-card p-4">
        <form action="{{ route('pickups.store') }}" method="POST" data-loading>
            @csrf
            <div class="row g-3 mb-4">
                @if ($activeMerchant)
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Merchant</label>
                        <input type="text" class="form-control" value="{{ $activeMerchant->business_name }}" disabled>
                    </div>
                @else
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Merchant *</label>
                        <select name="merchant_id" id="pickupMerchantSel" class="form-select" required>
                            <option value="">Select Merchant...</option>
                            @foreach ($merchants as $m)
                                <option value="{{ $m->id }}" data-name="{{ $m->owner_name }}" data-phone="{{ $m->phone }}" data-address="{{ $m->address }}">
                                    {{ $m->business_name }} ({{ $m->merchant_code }})
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Serving Branch</label>
                        <select name="branch_id" class="form-select">
                            <option value="">Merchant Default Branch</option>
                            @foreach ($branches as $br)
                                <option value="{{ $br->id }}">{{ $br->name }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif

                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Scheduled Date *</label>
                    <input type="date" name="scheduled_date" class="form-control" value="{{ old('scheduled_date', now()->toDateString()) }}" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Contact Name *</label>
                    <input type="text" name="contact_name" id="pkpContactName" class="form-control" value="{{ old('contact_name', $activeMerchant->owner_name ?? '') }}" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Contact Phone *</label>
                    <input type="text" name="contact_phone" id="pkpContactPhone" class="form-control" value="{{ old('contact_phone', $activeMerchant->phone ?? '') }}" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Estimated Parcel Count *</label>
                    <input type="number" name="estimated_parcel_count" min="1" class="form-control" value="{{ old('estimated_parcel_count', 5) }}" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Pickup Area</label>
                    <input type="text" name="pickup_area" class="form-control" value="{{ old('pickup_area') }}" placeholder="e.g. Banani / Mirpur">
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Time Slot</label>
                    <input type="text" name="scheduled_time_slot" class="form-control" value="{{ old('scheduled_time_slot', '2:00 PM - 5:00 PM') }}">
                </div>
                <div class="col-12">
                    <label class="form-label small fw-semibold">Pickup Address *</label>
                    <textarea name="pickup_address" id="pkpAddress" rows="2" class="form-control" required>{{ old('pickup_address', $activeMerchant->address ?? '') }}</textarea>
                </div>

                @if ($bookableParcels->isNotEmpty())
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Link Pre-Booked Parcels (Optional)</label>
                        <div class="row g-2 border rounded p-2 bg-light" style="max-height: 200px; overflow-y: auto;">
                            @foreach ($bookableParcels as $bp)
                                <div class="col-md-4">
                                    <div class="form-check small">
                                        <input class="form-check-input" type="checkbox" name="parcel_ids[]" value="{{ $bp->id }}" id="pkp_p_{{ $bp->id }}">
                                        <label class="form-check-label font-monospace" for="pkp_p_{{ $bp->id }}">{{ $bp->tracking_number }} ({{ $bp->receiver_name }})</label>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif

                <div class="col-12">
                    <label class="form-label small fw-semibold">Notes</label>
                    <textarea name="notes" rows="2" class="form-control">{{ old('notes') }}</textarea>
                </div>
            </div>
            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-primary">Submit Pickup Request</button>
                <a href="{{ route('pickups.index') }}" class="btn btn-outline-secondary">Cancel</a>
            </div>
        </form>
    </div>
@endsection

@push('scripts')
<script>
document.getElementById('pickupMerchantSel')?.addEventListener('change', (e) => {
    const opt = e.target.options[e.target.selectedIndex];
    if (opt && opt.value) {
        document.getElementById('pkpContactName').value = opt.dataset.name || '';
        document.getElementById('pkpContactPhone').value = opt.dataset.phone || '';
        document.getElementById('pkpAddress').value = opt.dataset.address || '';
    }
});
</script>
@endpush
