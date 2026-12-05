@php
    $isEdit = isset($parcel);
    $sourceParcel = $isEdit ? $parcel : ($duplicate ?? null);
    $existingCharge = $isEdit ? $parcel->charge : null;
    $user = auth()->user();

    $canCreateCompany = ! $activeMerchant && $user->can('create', \App\Modules\Organization\Models\Company::class);
    $canEditCompany = ! $activeMerchant && $user->can('companies.edit');
    $canCreateBranch = ! $activeMerchant && $user->can('create', \App\Modules\Organization\Models\Branch::class);
    $canEditBranch = ! $activeMerchant && $user->can('branches.edit');
    $canCreateMerchant = ! $activeMerchant && $user->can('create', \App\Modules\Merchant\Models\Merchant::class);
    $canEditMerchant = ! $activeMerchant && $user->can('merchants.edit');
    $canViewBookingSetup = ! $user->hasAnyRole(['Merchant', 'Customer'])
        && ($user->can('companies.view') || $user->can('branches.view') || $user->can('merchants.view'));

    $initialOriginBranchId = (int) old('origin_branch_id', $sourceParcel->origin_branch_id ?? ($activeBranchId ?? $user->primary_branch_id ?? 0));
    $initialDestinationBranchId = (int) old('destination_branch_id', $sourceParcel->destination_branch_id ?? 0);
    $initialMerchantId = (int) old('merchant_id', $sourceParcel->merchant_id ?? 0);

    $branchesCatalog = collect();
    $originIds = $originBranches->pluck('id')->all();
    $destIds = $destinationBranches->pluck('id')->all();
    foreach ($originBranches->merge($destinationBranches)->unique('id') as $br) {
        $branchesCatalog->push([
            'id' => (int) $br->id,
            'company_id' => (int) $br->company_id,
            'name' => $br->name,
            'code' => $br->code,
            'is_origin_accessible' => in_array($br->id, $originIds, true),
            'is_destination_active' => in_array($br->id, $destIds, true) && $br->operating_status === 'active',
        ]);
    }

    $merchantsCatalog = $merchants->map(fn ($m) => [
        'id' => (int) $m->id,
        'company_id' => (int) $m->company_id,
        'assigned_branch_id' => $m->assigned_branch_id ? (int) $m->assigned_branch_id : null,
        'business_name' => $m->business_name,
        'merchant_code' => $m->merchant_code,
        'phone' => $m->phone,
        'address' => $m->address,
        'district_id' => $m->district_id ? (int) $m->district_id : null,
        'status' => $m->status,
    ])->values();

    $initialManualFields = old('charge_form_mode') !== null
        ? (string) old('manual_charge_fields', '')
        : ($isEdit && $existingCharge ? implode(',', $existingCharge->pricing_snapshot_json['manual_overrides'] ?? []) : '');

    $defaultSurchargesTotal = $existingCharge
        ? number_format((float) ($existingCharge->fragile_charge + $existingCharge->express_charge + $existingCharge->packaging_charge + $existingCharge->insurance_charge + $existingCharge->remote_charge), 2, '.', '')
        : '0.00';
@endphp

<div class="row g-4">
    <div class="col-lg-8">
        <div class="erp-card p-4 mb-4">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h6 class="fw-bold text-primary mb-0">1. Booking Origin &amp; Merchant</h6>
                @if ($canViewBookingSetup)
                    <a href="{{ route('booking-setup.index') }}" class="btn btn-sm btn-outline-secondary">
                        <i class="bi bi-sliders2-vertical me-1"></i>Manage Company, Branch &amp; Merchant
                    </a>
                @endif
            </div>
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
                        <label class="form-label small fw-semibold" for="bookingCompanyId">Company *</label>
                        <div class="input-group">
                            <select name="company_id" id="bookingCompanyId" class="form-select charge-trigger" required>
                                @foreach ($companies as $comp)
                                    <option value="{{ $comp->id }}" @selected((int) $selectedCompanyId === (int) $comp->id)>{{ $comp->name }}</option>
                                @endforeach
                            </select>
                            @if ($canEditCompany)
                                <button type="button" class="btn btn-outline-secondary" id="btnQuickEditCompany" title="Edit Selected Company" aria-label="Edit Selected Company">
                                    <i class="bi bi-pencil"></i>
                                </button>
                            @endif
                            @if ($canCreateCompany)
                                <button type="button" class="btn btn-outline-primary" id="btnQuickAddCompany" title="Add New Company" aria-label="Add New Company">
                                    <i class="bi bi-plus-lg"></i>
                                </button>
                            @endif
                        </div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold" for="bookingOriginBranchId">Origin Branch *</label>
                        <div class="input-group">
                            <select name="origin_branch_id" id="bookingOriginBranchId" class="form-select charge-trigger" required>
                                @foreach ($originBranches as $br)
                                    <option value="{{ $br->id }}" data-company-id="{{ $br->company_id }}" @selected($initialOriginBranchId === (int) $br->id)>{{ $br->name }} ({{ $br->code }})</option>
                                @endforeach
                            </select>
                            @if ($canEditBranch)
                                <button type="button" class="btn btn-outline-secondary quick-edit-branch-btn" data-branch-target="origin" title="Edit Origin Branch" aria-label="Edit Origin Branch">
                                    <i class="bi bi-pencil"></i>
                                </button>
                            @endif
                            @if ($canCreateBranch)
                                <button type="button" class="btn btn-outline-primary quick-add-branch-btn" data-branch-target="origin" title="Add New Origin Branch" aria-label="Add New Origin Branch">
                                    <i class="bi bi-plus-lg"></i>
                                </button>
                            @endif
                        </div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold" for="bookingMerchantId">Merchant (Optional)</label>
                        <div class="input-group">
                            <select name="merchant_id" id="bookingMerchantId" class="form-select">
                                <option value="">Direct / Walk-In Sender</option>
                                @foreach ($merchants as $m)
                                    <option value="{{ $m->id }}"
                                            data-company-id="{{ $m->company_id }}"
                                            data-name="{{ $m->business_name }}"
                                            data-phone="{{ $m->phone }}"
                                            data-address="{{ $m->address }}"
                                            data-district-id="{{ $m->district_id }}"
                                            @selected($initialMerchantId === (int) $m->id)>
                                        {{ $m->business_name }} ({{ $m->merchant_code }})
                                    </option>
                                @endforeach
                            </select>
                            @if ($canEditMerchant)
                                <button type="button" class="btn btn-outline-secondary" id="btnQuickEditMerchant" title="Edit Selected Merchant" aria-label="Edit Selected Merchant">
                                    <i class="bi bi-pencil"></i>
                                </button>
                            @endif
                            @if ($canCreateMerchant)
                                <button type="button" class="btn btn-outline-primary" id="btnQuickAddMerchant" title="Add New Merchant" aria-label="Add New Merchant">
                                    <i class="bi bi-plus-lg"></i>
                                </button>
                            @endif
                        </div>
                    </div>
                @endif

                <div class="col-md-4">
                    <label class="form-label small fw-semibold" for="bookingDestinationBranchId">Destination Branch</label>
                    <div class="input-group">
                        <select name="destination_branch_id" id="bookingDestinationBranchId" class="form-select">
                            <option value="">Auto by Receiver Area / Same</option>
                            @foreach ($destinationBranches as $br)
                                <option value="{{ $br->id }}" data-company-id="{{ $br->company_id }}" @selected($initialDestinationBranchId === (int) $br->id)>{{ $br->name }} ({{ $br->code }})</option>
                            @endforeach
                        </select>
                        @if ($canEditBranch)
                            <button type="button" class="btn btn-outline-secondary quick-edit-branch-btn" data-branch-target="destination" title="Edit Destination Branch" aria-label="Edit Destination Branch">
                                <i class="bi bi-pencil"></i>
                            </button>
                        @endif
                        @if ($canCreateBranch)
                            <button type="button" class="btn btn-outline-primary quick-add-branch-btn" data-branch-target="destination" title="Add New Destination Branch" aria-label="Add New Destination Branch">
                                <i class="bi bi-plus-lg"></i>
                            </button>
                        @endif
                    </div>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Invoice / Order ID</label>
                    <input type="text" name="invoice_number" class="form-control" value="{{ old('invoice_number', $isEdit ? $parcel->invoice_number : '') }}" placeholder="e.g. ORD-9012">
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Booking Type *</label>
                    <select name="booking_type" id="bookingTypeSelect" class="form-select charge-trigger" required>
                        @foreach (\App\Modules\Parcel\Models\Parcel::BOOKING_TYPES as $k => $lbl)
                            <option value="{{ $k }}" @selected(old('booking_type', $sourceParcel->booking_type ?? 'regular') === $k)>{{ $lbl }}</option>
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
                    <input type="text" name="sender_name" id="senderName" class="form-control" value="{{ old('sender_name', $sourceParcel->sender_name ?? ($activeMerchant->business_name ?? '')) }}" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Sender Phone *</label>
                    <input type="text" name="sender_phone" id="senderPhone" class="form-control" value="{{ old('sender_phone', $sourceParcel->sender_phone ?? ($activeMerchant->phone ?? '')) }}" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Sender District</label>
                    <select name="sender_district_id" id="senderDistrictId" class="form-select charge-trigger">
                        <option value="">Select District</option>
                        @foreach ($districts as $d)
                            <option value="{{ $d->id }}" @selected((int) old('sender_district_id', $sourceParcel->sender_district_id ?? ($activeMerchant->district_id ?? 0)) === (int) $d->id)>{{ $d->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12">
                    <label class="form-label small fw-semibold">Sender Address *</label>
                    <textarea name="sender_address" id="senderAddress" rows="2" class="form-control" required>{{ old('sender_address', $sourceParcel->sender_address ?? ($activeMerchant->address ?? '')) }}</textarea>
                </div>
            </div>
        </div>

        <div class="erp-card p-4 mb-4">
            <h6 class="fw-bold text-primary mb-3">3. Receiver Information</h6>
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Receiver Name *</label>
                    <input type="text" name="receiver_name" class="form-control" value="{{ old('receiver_name', $sourceParcel->receiver_name ?? '') }}" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Receiver Phone *</label>
                    <input type="text" name="receiver_phone" class="form-control" value="{{ old('receiver_phone', $sourceParcel->receiver_phone ?? '') }}" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Alternative Phone</label>
                    <input type="text" name="receiver_alt_phone" class="form-control" value="{{ old('receiver_alt_phone', $sourceParcel->receiver_alt_phone ?? '') }}">
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Division</label>
                    <select name="receiver_division_id" id="rcvDivision" class="form-select">
                        <option value="">Select Division</option>
                        @foreach ($divisions as $div)
                            <option value="{{ $div->id }}" @selected((int) old('receiver_division_id', $sourceParcel->receiver_division_id ?? 0) === (int) $div->id)>{{ $div->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">District</label>
                    <select name="receiver_district_id" id="rcvDistrict" class="form-select charge-trigger">
                        <option value="">Select District</option>
                        @foreach ($receiverDistricts as $dist)
                            <option value="{{ $dist->id }}" @selected((int) old('receiver_district_id', $sourceParcel->receiver_district_id ?? 0) === (int) $dist->id)>{{ $dist->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Upazila / Thana</label>
                    <select name="receiver_upazila_id" id="rcvUpazila" class="form-select">
                        <option value="">Select Upazila</option>
                        @foreach ($receiverUpazilas as $upz)
                            <option value="{{ $upz->id }}" @selected((int) old('receiver_upazila_id', $sourceParcel->receiver_upazila_id ?? 0) === (int) $upz->id)>{{ $upz->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Delivery Area</label>
                    <select name="receiver_area_id" id="rcvArea" class="form-select charge-trigger">
                        <option value="">Select Area</option>
                        @foreach ($receiverAreas as $ar)
                            <option value="{{ $ar->id }}" @selected((int) old('receiver_area_id', $sourceParcel->receiver_area_id ?? 0) === (int) $ar->id)>{{ $ar->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-8">
                    <label class="form-label small fw-semibold">Full Delivery Address *</label>
                    <textarea name="receiver_address" rows="2" class="form-control" required>{{ old('receiver_address', $sourceParcel->receiver_address ?? '') }}</textarea>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Landmark</label>
                    <input type="text" name="receiver_landmark" class="form-control" value="{{ old('receiver_landmark', $sourceParcel->receiver_landmark ?? '') }}" placeholder="Near Mosque / Market">
                </div>
            </div>
        </div>

        <div class="erp-card p-4">
            <h6 class="fw-bold text-primary mb-3">4. Parcel &amp; Payment Details</h6>
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label small fw-semibold">Product Description *</label>
                    <input type="text" name="product_description" class="form-control" value="{{ old('product_description', $sourceParcel->product_description ?? '') }}" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Category *</label>
                    <select name="parcel_category" id="parcelCategory" class="form-select charge-trigger" required>
                        @foreach (\App\Modules\Parcel\Models\Parcel::CATEGORIES as $k => $lbl)
                            <option value="{{ $k }}" @selected(old('parcel_category', $sourceParcel->parcel_category ?? 'regular') === $k)>{{ $lbl }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Payment Type *</label>
                    <select name="payment_type" id="paymentType" class="form-select charge-trigger" required>
                        @foreach (\App\Modules\Parcel\Models\Parcel::PAYMENT_TYPES as $k => $lbl)
                            <option value="{{ $k }}" @selected(old('payment_type', $sourceParcel->payment_type ?? 'cod') === $k)>{{ $lbl }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Quantity *</label>
                    <input type="number" name="quantity" min="1" class="form-control" value="{{ old('quantity', $sourceParcel->quantity ?? 1) }}" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Weight (KG) *</label>
                    <input type="number" step="0.1" min="0.1" name="weight_kg" id="weightKg" class="form-control charge-trigger" value="{{ old('weight_kg', $sourceParcel->weight_kg ?? '1.0') }}" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Product Value</label>
                    <input type="number" step="0.01" min="0" name="product_value" class="form-control" value="{{ old('product_value', $sourceParcel->product_value ?? '0.00') }}">
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">COD Amount</label>
                    <input type="number" step="0.01" min="0" name="cod_amount" id="codAmount" class="form-control charge-trigger" value="{{ old('cod_amount', $sourceParcel->cod_amount ?? '0.00') }}">
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Parcel Photo (Optional)</label>
                    <input type="file" name="parcel_image" class="form-control" accept="image/*">
                </div>
                <div class="col-md-4 d-flex align-items-end gap-3 flex-wrap">
                    <div class="form-check mb-2">
                        <input class="form-check-input charge-trigger" type="checkbox" name="is_fragile" id="isFragile" value="1" @checked(old('is_fragile', $sourceParcel->is_fragile ?? false))>
                        <label class="form-check-label small fw-semibold" for="isFragile">Fragile Handling</label>
                    </div>
                    <div class="form-check mb-2">
                        <input class="form-check-input charge-trigger" type="checkbox" name="packaging_required" id="packagingRequired" value="1" @checked(old('packaging_required', (bool) ($existingCharge?->pricing_snapshot_json['packaging_required'] ?? false)))>
                        <label class="form-check-label small fw-semibold" for="packagingRequired">Protective Packaging</label>
                    </div>
                    <div class="form-check mb-2">
                        <input class="form-check-input charge-trigger" type="checkbox" name="insurance_required" id="insuranceRequired" value="1" @checked(old('insurance_required', (bool) ($existingCharge?->pricing_snapshot_json['insurance_required'] ?? false)))>
                        <label class="form-check-label small fw-semibold" for="insuranceRequired">Transit Insurance</label>
                    </div>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Promo Code (Optional)</label>
                    <input type="text" name="promo_code" id="promoCode" class="form-control text-uppercase" value="{{ old('promo_code', $existingCharge?->promo_code ?? '') }}" placeholder="e.g. WELCOME10">
                </div>
                <div class="col-12">
                    <label class="form-label small fw-semibold">Special Instructions</label>
                    <textarea name="special_instructions" rows="2" class="form-control">{{ old('special_instructions', $sourceParcel->special_instructions ?? '') }}</textarea>
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="erp-card p-4 position-sticky" style="top: 80px;">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h6 class="fw-bold mb-0"><i class="bi bi-calculator me-2 text-primary"></i>Live Charge Estimate</h6>
                @if (! $activeMerchant)
                    <div class="d-flex align-items-center gap-2">
                        <span id="chargeCustomBadge" class="badge text-bg-warning d-none">Edited</span>
                        <button type="button" id="resetAutoChargesBtn" class="btn btn-link btn-sm p-0 text-decoration-none d-none">Reset Auto</button>
                    </div>
                @endif
            </div>

            @if (! $activeMerchant)
                <input type="hidden" name="charge_form_mode" value="1">
                <input type="hidden" name="manual_charge_fields" id="manualChargeFieldsInput" value="{{ $initialManualFields }}">
            @endif

            <div class="vstack gap-2 small">
                <div class="row g-2 align-items-center">
                    <label for="estZone" class="col-6 text-muted fw-semibold mb-0">Pricing Zone</label>
                    <div class="col-6">
                        <select name="pricing_zone" id="estZone" class="form-select form-select-sm text-end fw-semibold charge-editable" data-field="pricing_zone" @disabled($activeMerchant)>
                            @foreach ([
                                'inside_city' => 'INSIDE_CITY',
                                'sub_city' => 'SUB_CITY',
                                'sub_urban' => 'SUB_URBAN',
                                'outside_city' => 'OUTSIDE_CITY',
                                'remote' => 'REMOTE',
                                'nationwide' => 'NATIONWIDE',
                            ] as $zKey => $zLabel)
                                <option value="{{ $zKey }}" @selected(old('pricing_zone', $existingCharge->pricing_zone ?? 'inside_city') === $zKey)>{{ $zLabel }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="row g-2 align-items-center">
                    <label for="estDelivery" class="col-7 text-muted fw-semibold mb-0">Base Delivery (1 KG)</label>
                    <div class="col-5">
                        <input type="number" step="0.01" min="0" name="delivery_charge" id="estDelivery" class="form-control form-control-sm text-end charge-editable" data-field="delivery_charge" value="{{ old('delivery_charge', $existingCharge?->delivery_charge ?? '60.00') }}" @readonly($activeMerchant)>
                    </div>
                </div>

                <div class="row g-2 align-items-center">
                    <label for="estExtra" class="col-7 text-muted fw-semibold mb-0">Extra Weight Charge</label>
                    <div class="col-5">
                        <input type="number" step="0.01" min="0" name="extra_weight_charge" id="estExtra" class="form-control form-control-sm text-end charge-editable" data-field="extra_weight_charge" value="{{ old('extra_weight_charge', $existingCharge?->extra_weight_charge ?? '0.00') }}" @readonly($activeMerchant)>
                    </div>
                </div>

                <div class="row g-2 align-items-center">
                    <label for="estCod" class="col-7 text-muted fw-semibold mb-0">COD Fee</label>
                    <div class="col-5">
                        <input type="number" step="0.01" min="0" name="cod_charge" id="estCod" class="form-control form-control-sm text-end charge-editable" data-field="cod_charge" value="{{ old('cod_charge', $existingCharge?->cod_charge ?? '0.00') }}" @readonly($activeMerchant)>
                    </div>
                </div>

                <div class="row g-2 align-items-center">
                    <div class="col-7">
                        <label for="estSurcharges" class="text-muted fw-semibold mb-0 d-block">Fragile / Express / Add-ons</label>
                        @if (! $activeMerchant)
                            <a class="small text-decoration-none" data-bs-toggle="collapse" href="#addonsBreakdownCollapse" role="button" aria-expanded="false">
                                <i class="bi bi-sliders2 me-1"></i>Edit add-on items
                            </a>
                        @endif
                    </div>
                    <div class="col-5">
                        <input type="number" step="0.01" min="0" name="surcharges_total" id="estSurcharges" class="form-control form-control-sm text-end charge-editable" data-field="surcharges_total" value="{{ old('surcharges_total', $defaultSurchargesTotal) }}" @readonly($activeMerchant)>
                    </div>
                </div>

                @if (! $activeMerchant)
                    <div class="collapse border rounded p-2 bg-light" id="addonsBreakdownCollapse">
                        <div class="row g-1 align-items-center mb-1">
                            <label for="estFragile" class="col-7 text-muted mb-0">Fragile Charge</label>
                            <div class="col-5"><input type="number" step="0.01" min="0" name="fragile_charge" id="estFragile" class="form-control form-control-sm text-end addon-item charge-editable" data-field="fragile_charge" value="{{ old('fragile_charge', $existingCharge?->fragile_charge ?? '0.00') }}"></div>
                        </div>
                        <div class="row g-1 align-items-center mb-1">
                            <label for="estExpress" class="col-7 text-muted mb-0">Express Charge</label>
                            <div class="col-5"><input type="number" step="0.01" min="0" name="express_charge" id="estExpress" class="form-control form-control-sm text-end addon-item charge-editable" data-field="express_charge" value="{{ old('express_charge', $existingCharge?->express_charge ?? '0.00') }}"></div>
                        </div>
                        <div class="row g-1 align-items-center mb-1">
                            <label for="estPackaging" class="col-7 text-muted mb-0">Packaging Charge</label>
                            <div class="col-5"><input type="number" step="0.01" min="0" name="packaging_charge" id="estPackaging" class="form-control form-control-sm text-end addon-item charge-editable" data-field="packaging_charge" value="{{ old('packaging_charge', $existingCharge?->packaging_charge ?? '0.00') }}"></div>
                        </div>
                        <div class="row g-1 align-items-center mb-1">
                            <label for="estInsurance" class="col-7 text-muted mb-0">Insurance Charge</label>
                            <div class="col-5"><input type="number" step="0.01" min="0" name="insurance_charge" id="estInsurance" class="form-control form-control-sm text-end addon-item charge-editable" data-field="insurance_charge" value="{{ old('insurance_charge', $existingCharge?->insurance_charge ?? '0.00') }}"></div>
                        </div>
                        <div class="row g-1 align-items-center">
                            <label for="estRemote" class="col-7 text-muted mb-0">Remote Charge</label>
                            <div class="col-5"><input type="number" step="0.01" min="0" name="remote_charge" id="estRemote" class="form-control form-control-sm text-end addon-item charge-editable" data-field="remote_charge" value="{{ old('remote_charge', $existingCharge?->remote_charge ?? '0.00') }}"></div>
                        </div>
                    </div>
                @endif

                <div class="row g-2 align-items-center">
                    <label for="estDiscount" class="col-7 text-muted fw-semibold mb-0">Promo / Discount</label>
                    <div class="col-5">
                        <div class="input-group input-group-sm">
                            <span class="input-group-text text-success px-1">&minus;</span>
                            <input type="number" step="0.01" min="0" name="discount_amount" id="estDiscount" class="form-control form-control-sm text-end text-success charge-editable" data-field="discount_amount" value="{{ old('discount_amount', $existingCharge?->discount_amount ?? '0.00') }}" @readonly($activeMerchant)>
                        </div>
                    </div>
                </div>

                <div class="row g-2 align-items-center border-top pt-2 mt-1">
                    <label for="estTotal" class="col-7 fw-bold mb-0">Total Delivery Charge</label>
                    <div class="col-5">
                        <input type="number" step="0.01" min="0" name="total_charge" id="estTotal" class="form-control form-control-sm text-end fw-bold text-primary charge-editable" data-field="total_charge" value="{{ old('total_charge', $existingCharge?->total_charge ?? '60.00') }}" @readonly($activeMerchant)>
                    </div>
                </div>

                <div class="row g-2 align-items-center">
                    <label for="estNet" class="col-7 text-muted fw-semibold mb-0">Est. Merchant Net Payable</label>
                    <div class="col-5">
                        <input type="number" step="0.01" name="merchant_net_payable" id="estNet" class="form-control form-control-sm text-end fw-semibold text-success charge-editable" data-field="merchant_net_payable" value="{{ old('merchant_net_payable', $existingCharge?->merchant_net_payable ?? '-60.00') }}" @readonly($activeMerchant)>
                    </div>
                </div>
            </div>

            <div id="estRuleHint" class="small text-muted mt-2">
                @if ($existingCharge?->pricingRule)
                    Rule: {{ $existingCharge->pricingRule->name }}
                @endif
            </div>
            <hr>
            <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">
                <i class="bi bi-check2-circle me-1"></i> {{ $isEdit ? 'Update Parcel Booking' : 'Confirm & Book Parcel' }}
            </button>
            <a href="{{ $isEdit ? route('parcels.show', $parcel) : route('parcels.index') }}" class="btn btn-outline-secondary w-100 mt-2">Cancel</a>
        </div>
    </div>
</div>
