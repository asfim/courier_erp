@extends('layouts.app')

@section('title', 'Register Merchant')
@section('page_title', 'Register New Merchant')

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('merchants.index') }}">Merchants</a></li>
    <li class="breadcrumb-item active">Register</li>
@endsection

@section('content')
    <div class="erp-card p-4">
        <form action="{{ route('merchants.store') }}" method="POST" enctype="multipart/form-data" data-loading>
            @csrf
            <h6 class="fw-bold text-primary mb-3">Business &amp; Contact Information</h6>
            <div class="row g-3 mb-4">
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Company *</label>
                    <select name="company_id" class="form-select" required>
                        @foreach ($companies as $comp)
                            <option value="{{ $comp->id }}" @selected((int) old('company_id', auth()->user()->company_id) === (int) $comp->id)>{{ $comp->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Assigned Pickup/Origin Branch</label>
                    <select name="assigned_branch_id" class="form-select">
                        <option value="">Auto / Default</option>
                        @foreach ($branches as $br)
                            <option value="{{ $br->id }}" @selected((int) old('assigned_branch_id') === (int) $br->id)>{{ $br->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Business Type *</label>
                    <select name="business_type" class="form-select" required>
                        @foreach (\App\Modules\Merchant\Models\Merchant::BUSINESS_TYPES as $k => $lbl)
                            <option value="{{ $k }}" @selected(old('business_type', 'ecommerce') === $k)>{{ $lbl }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Business Name *</label>
                    <input type="text" name="business_name" class="form-control" value="{{ old('business_name') }}" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Owner Name *</label>
                    <input type="text" name="owner_name" class="form-control" value="{{ old('owner_name') }}" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Primary Phone *</label>
                    <input type="text" name="phone" class="form-control" value="{{ old('phone') }}" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Email (Required for Portal Account)</label>
                    <input type="email" name="email" class="form-control" value="{{ old('email') }}">
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Division</label>
                    <select name="division_id" id="merchantDivision" class="form-select">
                        <option value="">Select Division</option>
                        @foreach ($divisions as $div)
                            <option value="{{ $div->id }}">{{ $div->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">District</label>
                    <select name="district_id" id="merchantDistrict" class="form-select">
                        <option value="">Select District</option>
                    </select>
                </div>
                <div class="col-12">
                    <label class="form-label small fw-semibold">Business Pickup Address *</label>
                    <textarea name="address" rows="2" class="form-control" required>{{ old('address') }}</textarea>
                </div>
            </div>

            <h6 class="fw-bold text-primary mb-3">Financial &amp; Payout Settings</h6>
            <div class="row g-3 mb-4">
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Settlement Cycle *</label>
                    <select name="settlement_cycle" class="form-select" required>
                        @foreach (\App\Modules\Merchant\Models\Merchant::SETTLEMENT_CYCLES as $k => $lbl)
                            <option value="{{ $k }}" @selected(old('settlement_cycle', 'weekly') === $k)>{{ $lbl }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">COD Charge % *</label>
                    <input type="number" step="0.01" name="cod_charge_percent" class="form-control" value="{{ old('cod_charge_percent', '1.00') }}" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Return Charge % *</label>
                    <input type="number" step="0.01" name="return_charge_percent" class="form-control" value="{{ old('return_charge_percent', '0.00') }}" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Custom Inside City Rate</label>
                    <input type="number" step="0.01" name="default_inside_city_charge" class="form-control" value="{{ old('default_inside_city_charge') }}" placeholder="Optional override">
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Mobile Banking</label>
                    <select name="mobile_banking_provider" class="form-select">
                        @foreach (['none' => 'None', 'bkash' => 'bKash', 'nagad' => 'Nagad', 'rocket' => 'Rocket'] as $k => $lbl)
                            <option value="{{ $k }}">{{ $lbl }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Mobile Wallet Number</label>
                    <input type="text" name="mobile_banking_number" class="form-control" value="{{ old('mobile_banking_number') }}">
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Bank Name</label>
                    <input type="text" name="bank_name" class="form-control" value="{{ old('bank_name') }}">
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Bank Account Number</label>
                    <input type="text" name="bank_account_number" class="form-control" value="{{ old('bank_account_number') }}">
                </div>
            </div>

            <h6 class="fw-bold text-primary mb-3">KYC Documents &amp; Portal Account</h6>
            <div class="row g-3 mb-4">
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">NID Number</label>
                    <input type="text" name="nid_number" class="form-control" value="{{ old('nid_number') }}">
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Trade License No.</label>
                    <input type="text" name="trade_license_number" class="form-control" value="{{ old('trade_license_number') }}">
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">NID Document</label>
                    <input type="file" name="nid_document" class="form-control">
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Trade License File</label>
                    <input type="file" name="trade_license" class="form-control">
                </div>
                <div class="col-md-6">
                    <div class="form-check mt-2">
                        <input class="form-check-input" type="checkbox" name="create_portal_user" id="createPortalUser" value="1" @checked(old('create_portal_user'))>
                        <label class="form-check-label small fw-semibold" for="createPortalUser">Create dedicated Merchant Portal login using Email above</label>
                    </div>
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-semibold">Portal Initial Password (if creating portal user)</label>
                    <input type="password" name="portal_password" class="form-control" minlength="8">
                </div>
            </div>

            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-primary">Register Merchant</button>
                <a href="{{ route('merchants.index') }}" class="btn btn-outline-secondary">Cancel</a>
            </div>
        </form>
    </div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const divSel = document.getElementById('merchantDivision');
    const distSel = document.getElementById('merchantDistrict');
    if (divSel && distSel) {
        divSel.addEventListener('change', async () => {
            distSel.innerHTML = '<option value="">Select District</option>';
            if (!divSel.value) return;
            const res = await fetch(`{{ url('locations/ajax/districts') }}/${divSel.value}`);
            const rows = await res.json();
            rows.forEach(r => distSel.insertAdjacentHTML('beforeend', `<option value="${r.id}">${r.name}</option>`));
        });
    }
});
</script>
@endpush
