@extends('layouts.app')

@section('title', 'Book New Parcel')
@section('page_title', $duplicate ? 'Duplicate Parcel Booking (From '.$duplicate->tracking_number.')' : 'Single Parcel Booking')
@section('page_subtitle', 'Creates an immutable tracking number and captures a booking-time pricing snapshot.')

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('parcels.index') }}">Parcels</a></li>
    <li class="breadcrumb-item active">Book</li>
@endsection

@section('content')
    <form action="{{ route('parcels.store') }}" method="POST" enctype="multipart/form-data" id="parcelBookingForm" data-loading>
        @csrf
        <input type="hidden" name="idempotency_key" value="{{ $idempotencyKey }}">

        <div class="row g-4">
            <div class="col-lg-8">
                <div class="erp-card p-4 mb-4">
                    <h6 class="fw-bold text-primary mb-3">1. Booking Origin &amp; Merchant</h6>
                    <div class="row g-3">
                        @if ($activeMerchant)
                            <input type="hidden" name="company_id" value="{{ $activeMerchant->company_id }}">
                            <input type="hidden" name="merchant_id" id="bookingMerchantId" value="{{ $activeMerchant->id }}">
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">Merchant</label>
                                <input type="text" class="form-control" value="{{ $activeMerchant->business_name }} ({{ $activeMerchant->merchant_code }})" disabled>
                            </div>
                        @else
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold">Company *</label>
                                <select name="company_id" class="form-select" required>
                                    @foreach ($companies as $comp)
                                        <option value="{{ $comp->id }}" @selected((int) old('company_id', $duplicate->company_id ?? auth()->user()->company_id) === (int) $comp->id)>{{ $comp->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold">Origin Branch *</label>
                                <select name="origin_branch_id" class="form-select" required>
                                    @foreach ($originBranches as $br)
                                        <option value="{{ $br->id }}" @selected((int) old('origin_branch_id', $duplicate->origin_branch_id ?? ($activeBranchId ?? auth()->user()->primary_branch_id)) === (int) $br->id)>{{ $br->name }} ({{ $br->code }})</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold">Merchant (Optional)</label>
                                <select name="merchant_id" id="bookingMerchantId" class="form-select">
                                    <option value="">Direct / Walk-In Sender</option>
                                    @foreach ($merchants as $m)
                                        <option value="{{ $m->id }}" data-name="{{ $m->business_name }}" data-phone="{{ $m->phone }}" data-address="{{ $m->address }}" @selected((int) old('merchant_id', $duplicate->merchant_id ?? 0) === (int) $m->id)>
                                            {{ $m->business_name }} ({{ $m->merchant_code }})
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                        @endif

                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Destination Branch</label>
                            <select name="destination_branch_id" class="form-select">
                                <option value="">Auto by Receiver Area / Same</option>
                                @foreach ($destinationBranches as $br)
                                    <option value="{{ $br->id }}" @selected((int) old('destination_branch_id', $duplicate->destination_branch_id ?? 0) === (int) $br->id)>{{ $br->name }} ({{ $br->code }})</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Invoice / Order ID</label>
                            <input type="text" name="invoice_number" class="form-control" value="{{ old('invoice_number') }}" placeholder="e.g. ORD-9012">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Booking Type *</label>
                            <select name="booking_type" id="bookingTypeSelect" class="form-select charge-trigger" required>
                                @foreach (\App\Modules\Parcel\Models\Parcel::BOOKING_TYPES as $k => $lbl)
                                    <option value="{{ $k }}" @selected(old('booking_type', $duplicate->booking_type ?? 'regular') === $k)>{{ $lbl }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                </div>

                <div class="erp-card p-4 mb-4">
                    <h6 class="fw-bold text-primary mb-3">2. Sender Information</h6>
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Sender Name *</label>
                            <input type="text" name="sender_name" id="senderName" class="form-control" value="{{ old('sender_name', $duplicate->sender_name ?? ($activeMerchant->business_name ?? '')) }}" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Sender Phone *</label>
                            <input type="text" name="sender_phone" id="senderPhone" class="form-control" value="{{ old('sender_phone', $duplicate->sender_phone ?? ($activeMerchant->phone ?? '')) }}" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Sender District</label>
                            <select name="sender_district_id" id="senderDistrictId" class="form-select charge-trigger">
                                <option value="">Select District</option>
                                @foreach (\App\Modules\Location\Models\District::orderBy('name')->get() as $d)
                                    <option value="{{ $d->id }}" @selected((int) old('sender_district_id', $duplicate->sender_district_id ?? ($activeMerchant->district_id ?? 0)) === (int) $d->id)>{{ $d->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold">Sender Address *</label>
                            <textarea name="sender_address" id="senderAddress" rows="2" class="form-control" required>{{ old('sender_address', $duplicate->sender_address ?? ($activeMerchant->address ?? '')) }}</textarea>
                        </div>
                    </div>
                </div>

                <div class="erp-card p-4 mb-4">
                    <h6 class="fw-bold text-primary mb-3">3. Receiver Information</h6>
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Receiver Name *</label>
                            <input type="text" name="receiver_name" class="form-control" value="{{ old('receiver_name', $duplicate->receiver_name ?? '') }}" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Receiver Phone *</label>
                            <input type="text" name="receiver_phone" class="form-control" value="{{ old('receiver_phone', $duplicate->receiver_phone ?? '') }}" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Alternative Phone</label>
                            <input type="text" name="receiver_alt_phone" class="form-control" value="{{ old('receiver_alt_phone', $duplicate->receiver_alt_phone ?? '') }}">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold">Division</label>
                            <select name="receiver_division_id" id="rcvDivision" class="form-select">
                                <option value="">Select Division</option>
                                @foreach ($divisions as $div)
                                    <option value="{{ $div->id }}">{{ $div->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold">District</label>
                            <select name="receiver_district_id" id="rcvDistrict" class="form-select charge-trigger">
                                <option value="">Select District</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold">Upazila / Thana</label>
                            <select name="receiver_upazila_id" id="rcvUpazila" class="form-select">
                                <option value="">Select Upazila</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold">Delivery Area</label>
                            <select name="receiver_area_id" id="rcvArea" class="form-select charge-trigger">
                                <option value="">Select Area</option>
                            </select>
                        </div>
                        <div class="col-md-8">
                            <label class="form-label small fw-semibold">Full Delivery Address *</label>
                            <textarea name="receiver_address" rows="2" class="form-control" required>{{ old('receiver_address', $duplicate->receiver_address ?? '') }}</textarea>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Landmark</label>
                            <input type="text" name="receiver_landmark" class="form-control" value="{{ old('receiver_landmark', $duplicate->receiver_landmark ?? '') }}" placeholder="Near Mosque / Market">
                        </div>
                    </div>
                </div>

                <div class="erp-card p-4">
                    <h6 class="fw-bold text-primary mb-3">4. Parcel &amp; Payment Details</h6>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Product Description *</label>
                            <input type="text" name="product_description" class="form-control" value="{{ old('product_description', $duplicate->product_description ?? '') }}" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold">Category *</label>
                            <select name="parcel_category" id="parcelCategory" class="form-select charge-trigger" required>
                                @foreach (\App\Modules\Parcel\Models\Parcel::CATEGORIES as $k => $lbl)
                                    <option value="{{ $k }}" @selected(old('parcel_category', $duplicate->parcel_category ?? 'regular') === $k)>{{ $lbl }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold">Payment Type *</label>
                            <select name="payment_type" id="paymentType" class="form-select charge-trigger" required>
                                @foreach (\App\Modules\Parcel\Models\Parcel::PAYMENT_TYPES as $k => $lbl)
                                    <option value="{{ $k }}" @selected(old('payment_type', $duplicate->payment_type ?? 'cod') === $k)>{{ $lbl }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold">Quantity *</label>
                            <input type="number" name="quantity" min="1" class="form-control" value="{{ old('quantity', $duplicate->quantity ?? 1) }}" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold">Weight (KG) *</label>
                            <input type="number" step="0.1" min="0.1" name="weight_kg" id="weightKg" class="form-control charge-trigger" value="{{ old('weight_kg', $duplicate->weight_kg ?? '1.0') }}" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold">Product Value</label>
                            <input type="number" step="0.01" min="0" name="product_value" class="form-control" value="{{ old('product_value', $duplicate->product_value ?? '0.00') }}">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold">COD Amount</label>
                            <input type="number" step="0.01" min="0" name="cod_amount" id="codAmount" class="form-control charge-trigger" value="{{ old('cod_amount', $duplicate->cod_amount ?? '0.00') }}">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Parcel Photo (Optional)</label>
                            <input type="file" name="parcel_image" class="form-control" accept="image/*">
                        </div>
                        <div class="col-md-4 d-flex align-items-end gap-3 flex-wrap">
                            <div class="form-check mb-2">
                                <input class="form-check-input charge-trigger" type="checkbox" name="is_fragile" id="isFragile" value="1" @checked(old('is_fragile', $duplicate->is_fragile ?? false))>
                                <label class="form-check-label small fw-semibold" for="isFragile">Fragile Handling</label>
                            </div>
                            <div class="form-check mb-2">
                                <input class="form-check-input charge-trigger" type="checkbox" name="packaging_required" id="packagingRequired" value="1" @checked(old('packaging_required'))>
                                <label class="form-check-label small fw-semibold" for="packagingRequired">Protective Packaging</label>
                            </div>
                            <div class="form-check mb-2">
                                <input class="form-check-input charge-trigger" type="checkbox" name="insurance_required" id="insuranceRequired" value="1" @checked(old('insurance_required'))>
                                <label class="form-check-label small fw-semibold" for="insuranceRequired">Transit Insurance</label>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Promo Code (Optional)</label>
                            <input type="text" name="promo_code" id="promoCode" class="form-control text-uppercase" value="{{ old('promo_code') }}" placeholder="e.g. WELCOME10">
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold">Special Instructions</label>
                            <textarea name="special_instructions" rows="2" class="form-control">{{ old('special_instructions', $duplicate->special_instructions ?? '') }}</textarea>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-4">
                <div class="erp-card p-4 position-sticky" style="top: 80px;">
                    <h6 class="fw-bold mb-3"><i class="bi bi-calculator me-2 text-primary"></i>Live Charge Estimate</h6>
                    <dl class="row small mb-0">
                        <dt class="col-7 text-muted">Pricing Zone</dt><dd class="col-5 text-end text-uppercase fw-semibold" id="estZone">inside_city</dd>
                        <dt class="col-7 text-muted">Base Delivery (1 KG)</dt><dd class="col-5 text-end" id="estDelivery">60.00</dd>
                        <dt class="col-7 text-muted">Extra Weight Charge</dt><dd class="col-5 text-end" id="estExtra">0.00</dd>
                        <dt class="col-7 text-muted">COD Fee</dt><dd class="col-5 text-end" id="estCod">0.00</dd>
                        <dt class="col-7 text-muted">Fragile / Express / Add-ons</dt><dd class="col-5 text-end" id="estSurcharges">0.00</dd>
                        <dt class="col-7 text-muted">Promo / Discount</dt><dd class="col-5 text-end text-success" id="estDiscount">0.00</dd>
                        <dt class="col-7 border-top pt-2 fw-bold">Total Delivery Charge</dt><dd class="col-5 border-top pt-2 text-end fw-bold text-primary fs-6" id="estTotal">60.00</dd>
                        <dt class="col-7 text-muted">Est. Merchant Net Payable</dt><dd class="col-5 text-end fw-semibold text-success" id="estNet">0.00</dd>
                    </dl>
                    <div id="estRuleHint" class="small text-muted mt-2"></div>
                    <hr>
                    <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">
                        <i class="bi bi-check2-circle me-1"></i> Confirm &amp; Book Parcel
                    </button>
                    <a href="{{ route('parcels.index') }}" class="btn btn-outline-secondary w-100 mt-2">Cancel</a>
                </div>
            </div>
        </div>
    </form>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const merchantSel = document.getElementById('bookingMerchantId');
    if (merchantSel && merchantSel.tagName === 'SELECT') {
        merchantSel.addEventListener('change', () => {
            const opt = merchantSel.options[merchantSel.selectedIndex];
            if (opt && opt.value) {
                document.getElementById('senderName').value = opt.dataset.name || '';
                document.getElementById('senderPhone').value = opt.dataset.phone || '';
                document.getElementById('senderAddress').value = opt.dataset.address || '';
            }
            refreshEstimate();
        });
    }

    const rcvDiv = document.getElementById('rcvDivision');
    const rcvDist = document.getElementById('rcvDistrict');
    const rcvUpz = document.getElementById('rcvUpazila');
    const rcvArea = document.getElementById('rcvArea');

    rcvDiv?.addEventListener('change', async () => {
        rcvDist.innerHTML = '<option value="">Select District</option>';
        rcvUpz.innerHTML = '<option value="">Select Upazila</option>';
        rcvArea.innerHTML = '<option value="">Select Area</option>';
        if (!rcvDiv.value) return;
        const rows = await (await fetch(`{{ url('locations/ajax/districts') }}/${rcvDiv.value}`)).json();
        rows.forEach(r => rcvDist.insertAdjacentHTML('beforeend', `<option value="${r.id}">${r.name}</option>`));
    });

    rcvDist?.addEventListener('change', async () => {
        rcvUpz.innerHTML = '<option value="">Select Upazila</option>';
        rcvArea.innerHTML = '<option value="">Select Area</option>';
        if (!rcvDist.value) { refreshEstimate(); return; }
        const rows = await (await fetch(`{{ url('locations/ajax/upazilas') }}/${rcvDist.value}`)).json();
        rows.forEach(r => rcvUpz.insertAdjacentHTML('beforeend', `<option value="${r.id}">${r.name}</option>`));
        refreshEstimate();
    });

    rcvUpz?.addEventListener('change', async () => {
        rcvArea.innerHTML = '<option value="">Select Area</option>';
        if (!rcvUpz.value) return;
        const rows = await (await fetch(`{{ url('locations/ajax/areas') }}/${rcvUpz.value}`)).json();
        rows.forEach(r => rcvArea.insertAdjacentHTML('beforeend', `<option value="${r.id}">${r.name}</option>`));
    });

    async function refreshEstimate() {
        const token = document.querySelector('meta[name="csrf-token"]')?.content;
        const payload = {
            merchant_id: document.getElementById('bookingMerchantId')?.value || null,
            sender_district_id: document.getElementById('senderDistrictId')?.value || null,
            receiver_district_id: rcvDist?.value || null,
            receiver_area_id: rcvArea?.value || null,
            weight_kg: document.getElementById('weightKg')?.value || 1,
            cod_amount: document.getElementById('codAmount')?.value || 0,
            payment_type: document.getElementById('paymentType')?.value || 'cod',
            booking_type: document.getElementById('bookingTypeSelect')?.value || 'regular',
            parcel_category: document.getElementById('parcelCategory')?.value || 'regular',
            product_value: document.querySelector('input[name="product_value"]')?.value || 0,
            is_fragile: document.getElementById('isFragile')?.checked ? 1 : 0,
            packaging_required: document.getElementById('packagingRequired')?.checked ? 1 : 0,
            insurance_required: document.getElementById('insuranceRequired')?.checked ? 1 : 0,
            promo_code: document.getElementById('promoCode')?.value || '',
        };
        try {
            const res = await fetch(`{{ route('parcels.estimate') }}`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token, 'Accept': 'application/json' },
                body: JSON.stringify(payload)
            });
            const data = await res.json();
            document.getElementById('estZone').textContent = data.pricing_zone;
            document.getElementById('estDelivery').textContent = data.delivery_charge;
            document.getElementById('estExtra').textContent = data.extra_weight_charge;
            document.getElementById('estCod').textContent = data.cod_charge;
            const sur = (parseFloat(data.fragile_charge) + parseFloat(data.express_charge) + parseFloat(data.packaging_charge || 0) + parseFloat(data.insurance_charge || 0) + parseFloat(data.remote_charge)).toFixed(2);
            document.getElementById('estSurcharges').textContent = sur;
            const discEl = document.getElementById('estDiscount');
            if (discEl) discEl.textContent = '-' + (data.discount_amount || '0.00');
            document.getElementById('estTotal').textContent = data.total_charge;
            document.getElementById('estNet').textContent = data.merchant_net_payable;
            const hintEl = document.getElementById('estRuleHint');
            if (hintEl) {
                const msgs = [];
                if (data.applied_rule_name) msgs.push('Rule: ' + data.applied_rule_name);
                if (data.promo_message) msgs.push(data.promo_message);
                hintEl.textContent = msgs.join(' • ');
            }
        } catch (e) {}
    }

    document.querySelectorAll('.charge-trigger').forEach(el => el.addEventListener('change', refreshEstimate));
    document.getElementById('codAmount')?.addEventListener('input', refreshEstimate);
    document.getElementById('weightKg')?.addEventListener('input', refreshEstimate);
    document.getElementById('promoCode')?.addEventListener('change', refreshEstimate);
    document.querySelector('input[name="product_value"]')?.addEventListener('input', refreshEstimate);
    refreshEstimate();
});
</script>
@endpush
