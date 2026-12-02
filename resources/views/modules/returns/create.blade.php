@extends('layouts.app')

@section('title', 'New Return or Exchange Request')
@section('page_title', 'Request Return or Exchange')
@section('page_subtitle', 'Submit a parcel return or replacement exchange order linked to its original tracking number.')

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('returns.index') }}">Returns &amp; Exchanges</a></li>
    <li class="breadcrumb-item active">New Request</li>
@endsection

@section('page_actions')
    <a href="{{ route('returns.index') }}" class="btn btn-outline-secondary btn-sm">Back to List</a>
@endsection

@section('content')
    <div class="row g-4">
        <div class="col-lg-6">
            <div class="erp-card p-4">
                <h6 class="fw-bold text-primary mb-3"><i class="bi bi-arrow-return-left me-2"></i>Submit Return Request</h6>
                <form method="POST" action="{{ route('returns.store') }}">
                    @csrf
                    <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Eligible Parcel *</label>
                        <select name="parcel_id" class="form-select form-select-sm" required>
                            <option value="">-- Select Parcel --</option>
                            @foreach ($eligibleParcels as $p)
                                <option value="{{ $p->id }}" @selected((int) old('parcel_id', optional($selectedParcel)->id) === (int) $p->id)>
                                    {{ $p->tracking_number }} &bull; {{ $p->current_status }} &bull; {{ $p->product_description }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Return Type *</label>
                            <select name="return_type" class="form-select form-select-sm" required>
                                @foreach (\App\Modules\ReturnExchange\Models\ReturnRequest::TYPES as $k => $lbl)
                                    <option value="{{ $k }}">{{ $lbl }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Reason Code *</label>
                            <select name="reason_code" class="form-select form-select-sm" required>
                                @foreach (\App\Modules\ReturnExchange\Models\ReturnRequest::REASONS as $k => $lbl)
                                    <option value="{{ $k }}">{{ $lbl }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    @if (! auth()->user()->hasAnyRole(['Merchant', 'Customer']))
                        <div class="mb-3">
                            <label class="form-label small fw-semibold">Return Fee Override (Optional)</label>
                            <input type="number" step="0.01" min="0" name="return_charge" class="form-control form-control-sm" placeholder="Auto-computed from merchant % if blank">
                        </div>
                    @endif

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Pickup / Return Address (Optional)</label>
                        <input type="text" name="pickup_address" class="form-control form-control-sm" value="{{ old('pickup_address', optional($selectedParcel)->receiver_address) }}">
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Details / Remarks</label>
                        <textarea name="reason_details" rows="2" class="form-control form-control-sm" placeholder="Condition or customer note"></textarea>
                    </div>

                    <button type="submit" class="btn btn-sm btn-primary w-100">Submit Return Request</button>
                </form>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="erp-card p-4">
                <h6 class="fw-bold text-info-emphasis mb-3"><i class="bi bi-arrow-left-right me-2"></i>Create Exchange Order</h6>
                <form method="POST" action="{{ route('returns.exchanges.store') }}">
                    @csrf
                    <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Original Parcel *</label>
                        <select name="original_parcel_id" class="form-select form-select-sm" required>
                            <option value="">-- Select Parcel --</option>
                            @foreach ($eligibleParcels as $p)
                                <option value="{{ $p->id }}" @selected((int) old('original_parcel_id', optional($selectedParcel)->id) === (int) $p->id)>
                                    {{ $p->tracking_number }} &bull; {{ $p->current_status }} &bull; {{ $p->product_description }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Exchange Reason *</label>
                        <input type="text" name="exchange_reason" class="form-control form-control-sm" placeholder="e.g. Wrong size, replace with L" required>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-md-8">
                            <label class="form-label small fw-semibold">Replacement Item Description *</label>
                            <input type="text" name="replacement_description" class="form-control form-control-sm" placeholder="Replacement Cotton Jacket (Size L)" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Weight (KG)</label>
                            <input type="number" step="0.1" min="0.1" name="replacement_weight_kg" value="1.0" class="form-control form-control-sm">
                        </div>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">COD Difference to Collect</label>
                            <input type="number" step="0.01" min="0" name="cod_difference_amount" value="0.00" class="form-control form-control-sm">
                        </div>
                        @if (! auth()->user()->hasAnyRole(['Merchant', 'Customer']))
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">Exchange Fee</label>
                                <input type="number" step="0.01" min="0" name="exchange_charge" value="0.00" class="form-control form-control-sm">
                            </div>
                        @endif
                    </div>

                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" name="create_return_request" id="createReturnChk" value="1" checked>
                        <label class="form-check-label small" for="createReturnChk">Also initiate reverse Return Request for the original parcel</label>
                    </div>

                    <button type="submit" class="btn btn-sm btn-outline-primary w-100">Submit Exchange Order</button>
                </form>
            </div>
        </div>
    </div>
@endsection
