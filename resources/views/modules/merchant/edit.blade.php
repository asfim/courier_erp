@extends('layouts.app')

@section('title', 'Edit Merchant')
@section('page_title', 'Edit Merchant: '.$merchant->business_name)

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('merchants.index') }}">Merchants</a></li>
    <li class="breadcrumb-item active">Edit</li>
@endsection

@section('content')
    <div class="erp-card p-4">
        <form action="{{ route('merchants.update', $merchant) }}" method="POST" enctype="multipart/form-data" data-loading>
            @csrf @method('PUT')
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Business Name *</label>
                    <input type="text" name="business_name" class="form-control" value="{{ old('business_name', $merchant->business_name) }}" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Owner Name *</label>
                    <input type="text" name="owner_name" class="form-control" value="{{ old('owner_name', $merchant->owner_name) }}" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Business Type *</label>
                    <select name="business_type" class="form-select" required>
                        @foreach (\App\Modules\Merchant\Models\Merchant::BUSINESS_TYPES as $k => $lbl)
                            <option value="{{ $k }}" @selected(old('business_type', $merchant->business_type) === $k)>{{ $lbl }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Phone *</label>
                    <input type="text" name="phone" class="form-control" value="{{ old('phone', $merchant->phone) }}" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Email</label>
                    <input type="email" name="email" class="form-control" value="{{ old('email', $merchant->email) }}">
                </div>
                @unless (auth()->user()->hasRole('Merchant'))
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Assigned Branch</label>
                        <select name="assigned_branch_id" class="form-select">
                            <option value="">Unassigned</option>
                            @foreach ($branches as $br)
                                <option value="{{ $br->id }}" @selected((int) old('assigned_branch_id', $merchant->assigned_branch_id) === (int) $br->id)>{{ $br->name }}</option>
                            @endforeach
                        </select>
                    </div>
                @endunless
                <div class="col-12">
                    <label class="form-label small fw-semibold">Address *</label>
                    <textarea name="address" rows="2" class="form-control" required>{{ old('address', $merchant->address) }}</textarea>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Settlement Cycle *</label>
                    <select name="settlement_cycle" class="form-select" required>
                        @foreach (\App\Modules\Merchant\Models\Merchant::SETTLEMENT_CYCLES as $k => $lbl)
                            <option value="{{ $k }}" @selected(old('settlement_cycle', $merchant->settlement_cycle) === $k)>{{ $lbl }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Mobile Banking</label>
                    <select name="mobile_banking_provider" class="form-select">
                        @foreach (['none' => 'None', 'bkash' => 'bKash', 'nagad' => 'Nagad', 'rocket' => 'Rocket'] as $k => $lbl)
                            <option value="{{ $k }}" @selected(old('mobile_banking_provider', $merchant->mobile_banking_provider) === $k)>{{ $lbl }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Wallet Number</label>
                    <input type="text" name="mobile_banking_number" class="form-control" value="{{ old('mobile_banking_number', $merchant->mobile_banking_number) }}">
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Bank Account No.</label>
                    <input type="text" name="bank_account_number" class="form-control" value="{{ old('bank_account_number', $merchant->bank_account_number) }}">
                </div>
                @unless (auth()->user()->hasRole('Merchant'))
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">COD Charge %</label>
                        <input type="number" step="0.01" name="cod_charge_percent" class="form-control" value="{{ old('cod_charge_percent', $merchant->cod_charge_percent) }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Return Charge %</label>
                        <input type="number" step="0.01" name="return_charge_percent" class="form-control" value="{{ old('return_charge_percent', $merchant->return_charge_percent) }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Inside City Override</label>
                        <input type="number" step="0.01" name="default_inside_city_charge" class="form-control" value="{{ old('default_inside_city_charge', $merchant->default_inside_city_charge) }}">
                    </div>
                @endunless
            </div>

            <div class="mt-4 d-flex gap-2">
                <button type="submit" class="btn btn-primary">Save Changes</button>
                <a href="{{ route('merchants.show', $merchant) }}" class="btn btn-outline-secondary">Cancel</a>
            </div>
        </form>
    </div>
@endsection
