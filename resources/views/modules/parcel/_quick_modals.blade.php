@if (! $activeMerchant && (auth()->user()->can('create', \App\Modules\Organization\Models\Company::class) || auth()->user()->can('companies.edit')))
    <div class="modal fade" id="quickAddCompanyModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <form id="quickAddCompanyForm">
                    <input type="hidden" name="_method" id="quickCompanyMethod" value="POST">
                    <div class="modal-header">
                        <h5 class="modal-title fw-bold" id="quickCompanyModalTitle"><i class="bi bi-building-add me-2 text-primary"></i>Add New Company</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div id="quickCompanyErrors" class="alert alert-danger small d-none"></div>
                        <div class="row g-3">
                            <div class="col-md-8">
                                <label class="form-label small fw-semibold">Company Name *</label>
                                <input type="text" name="name" id="quickCompanyName" class="form-control" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold">Company Code *</label>
                                <input type="text" name="code" id="quickCompanyCode" class="form-control font-monospace text-uppercase" placeholder="e.g. EXP01" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold">Phone</label>
                                <input type="text" name="phone" id="quickCompanyPhone" class="form-control">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold">Email</label>
                                <input type="email" name="email" id="quickCompanyEmail" class="form-control">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label small fw-semibold">Currency *</label>
                                <input type="text" name="currency" id="quickCompanyCurrency" class="form-control" value="{{ config('erp.currency', 'BDT') }}" required>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label small fw-semibold">Status *</label>
                                <select name="status" id="quickCompanyStatus" class="form-select" required>
                                    <option value="active" selected>Active</option>
                                    <option value="inactive">Inactive</option>
                                </select>
                            </div>
                            <input type="hidden" name="timezone" id="quickCompanyTimezone" value="{{ config('erp.timezone', 'Asia/Dhaka') }}">
                            <div class="col-12">
                                <label class="form-label small fw-semibold">Headquarters Address</label>
                                <textarea name="address" id="quickCompanyAddress" rows="2" class="form-control"></textarea>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary" id="quickCompanySubmitBtn">Save &amp; Select Company</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endif

@if (! $activeMerchant && (auth()->user()->can('create', \App\Modules\Organization\Models\Branch::class) || auth()->user()->can('branches.edit')))
    <div class="modal fade" id="quickAddBranchModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <form id="quickAddBranchForm">
                    <input type="hidden" name="_method" id="quickBranchMethod" value="POST">
                    <input type="hidden" id="quickBranchTarget" value="origin">
                    <div class="modal-header">
                        <h5 class="modal-title fw-bold" id="quickAddBranchModalTitle"><i class="bi bi-diagram-3 me-2 text-primary"></i>Add New Branch</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div id="quickBranchErrors" class="alert alert-danger small d-none"></div>
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold">Company *</label>
                                <select name="company_id" id="quickBranchCompanyId" class="form-select" required>
                                    @foreach ($companies as $comp)
                                        <option value="{{ $comp->id }}">{{ $comp->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-5">
                                <label class="form-label small fw-semibold">Branch Name *</label>
                                <input type="text" name="name" id="quickBranchName" class="form-control" required>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-semibold">Branch Code *</label>
                                <input type="text" name="code" id="quickBranchCode" class="form-control font-monospace text-uppercase" placeholder="e.g. DHK-02" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold">Branch Type *</label>
                                <select name="branch_type" id="quickBranchType" class="form-select" required>
                                    @foreach (\App\Modules\Organization\Models\Branch::TYPES as $key => $label)
                                        <option value="{{ $key }}">{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold">Operating Status *</label>
                                <select name="operating_status" id="quickBranchStatus" class="form-select" required>
                                    @foreach (\App\Modules\Organization\Models\Branch::OPERATING_STATUSES as $key => $label)
                                        <option value="{{ $key }}" @selected($key === 'active')>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold">Phone</label>
                                <input type="text" name="phone" id="quickBranchPhone" class="form-control">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">District</label>
                                <input type="text" name="district" id="quickBranchDistrict" class="form-control">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">Area</label>
                                <input type="text" name="area" id="quickBranchArea" class="form-control">
                            </div>
                            <div class="col-12">
                                <label class="form-label small fw-semibold">Full Address</label>
                                <textarea name="address" id="quickBranchAddress" rows="2" class="form-control"></textarea>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary" id="quickBranchSubmitBtn">Save &amp; Select Branch</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endif

@if (! $activeMerchant && (auth()->user()->can('create', \App\Modules\Merchant\Models\Merchant::class) || auth()->user()->can('merchants.edit')))
    <div class="modal fade" id="quickAddMerchantModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <form id="quickAddMerchantForm">
                    <input type="hidden" name="_method" id="quickMerchantMethod" value="POST">
                    <div class="modal-header">
                        <h5 class="modal-title fw-bold" id="quickMerchantModalTitle"><i class="bi bi-shop me-2 text-primary"></i>Add New Merchant</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div id="quickMerchantErrors" class="alert alert-danger small d-none"></div>
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold">Company *</label>
                                <select name="company_id" id="quickMerchantCompanyId" class="form-select" required>
                                    @foreach ($companies as $comp)
                                        <option value="{{ $comp->id }}">{{ $comp->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold">Assigned Branch</label>
                                <select name="assigned_branch_id" id="quickMerchantBranchId" class="form-select">
                                    <option value="">Auto / Default</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold">Business Type *</label>
                                <select name="business_type" id="quickMerchantBusinessType" class="form-select" required>
                                    @foreach (\App\Modules\Merchant\Models\Merchant::BUSINESS_TYPES as $k => $lbl)
                                        <option value="{{ $k }}" @selected($k === 'ecommerce')>{{ $lbl }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">Business Name *</label>
                                <input type="text" name="business_name" id="quickMerchantBusinessName" class="form-control" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">Owner Name *</label>
                                <input type="text" name="owner_name" id="quickMerchantOwnerName" class="form-control" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold">Primary Phone *</label>
                                <input type="text" name="phone" id="quickMerchantPhone" class="form-control" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold">Email</label>
                                <input type="email" name="email" id="quickMerchantEmail" class="form-control">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold">District</label>
                                <select name="district_id" id="quickMerchantDistrictId" class="form-select">
                                    <option value="">Select District</option>
                                    @foreach ($districts as $d)
                                        <option value="{{ $d->id }}">{{ $d->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-12">
                                <label class="form-label small fw-semibold">Business Pickup Address *</label>
                                <textarea name="address" id="quickMerchantAddress" rows="2" class="form-control" required></textarea>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-semibold">Settlement Cycle *</label>
                                <select name="settlement_cycle" id="quickMerchantSettlement" class="form-select" required>
                                    @foreach (\App\Modules\Merchant\Models\Merchant::SETTLEMENT_CYCLES as $k => $lbl)
                                        <option value="{{ $k }}" @selected($k === 'weekly')>{{ $lbl }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-semibold">COD Charge % *</label>
                                <input type="number" step="0.01" min="0" max="25" name="cod_charge_percent" id="quickMerchantCodPct" class="form-control" value="1.00" required>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-semibold">Return Charge % *</label>
                                <input type="number" step="0.01" min="0" max="100" name="return_charge_percent" id="quickMerchantRetPct" class="form-control" value="0.00" required>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-semibold">Inside City Rate</label>
                                <input type="number" step="0.01" min="0" name="default_inside_city_charge" id="quickMerchantInsideRate" class="form-control" placeholder="Optional">
                            </div>
                            <input type="hidden" name="mobile_banking_provider" id="quickMerchantMfsProvider" value="none">
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary" id="quickMerchantSubmitBtn">Save &amp; Select Merchant</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endif
