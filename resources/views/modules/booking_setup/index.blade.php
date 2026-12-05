@extends('layouts.app')

@section('title', 'Company, Branch & Merchant Setup')
@section('page_title', 'Company, Branch & Merchant Setup')
@section('page_subtitle', 'Add, edit, update, and archive companies, origin/destination branches, and merchants in one dedicated place.')

@section('breadcrumbs')
    <li class="breadcrumb-item active">Company, Branch &amp; Merchant</li>
@endsection

@section('page_actions')
    @can('create', \App\Modules\Parcel\Models\Parcel::class)
        <a href="{{ route('parcels.create') }}" class="btn btn-primary btn-sm">
            <i class="bi bi-plus-square me-1"></i>Book New Parcel
        </a>
    @endcan
@endsection

@section('content')
    <ul class="nav nav-tabs mb-3" role="tablist">
        @if ($canViewCompanies)
            <li class="nav-item">
                <a class="nav-link {{ $activeTab === 'companies' ? 'active fw-semibold' : '' }}"
                   href="{{ route('booking-setup.index', ['tab' => 'companies']) }}">
                    <i class="bi bi-building me-1"></i>Companies
                    <span class="badge text-bg-light border text-dark ms-1">{{ $companies->total() }}</span>
                </a>
            </li>
        @endif
        @if ($canViewBranches)
            <li class="nav-item">
                <a class="nav-link {{ $activeTab === 'branches' ? 'active fw-semibold' : '' }}"
                   href="{{ route('booking-setup.index', ['tab' => 'branches']) }}">
                    <i class="bi bi-diagram-3 me-1"></i>Origin &amp; Destination Branches
                    <span class="badge text-bg-light border text-dark ms-1">{{ $branches->total() }}</span>
                </a>
            </li>
        @endif
        @if ($canViewMerchants)
            <li class="nav-item">
                <a class="nav-link {{ $activeTab === 'merchants' ? 'active fw-semibold' : '' }}"
                   href="{{ route('booking-setup.index', ['tab' => 'merchants']) }}">
                    <i class="bi bi-shop me-1"></i>Merchants
                    <span class="badge text-bg-light border text-dark ms-1">{{ $merchants->total() }}</span>
                </a>
            </li>
        @endif
    </ul>

    {{-- COMPANIES TAB --}}
    @if ($activeTab === 'companies' && $canViewCompanies)
        <div class="erp-card p-3 mb-3">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                <form method="GET" action="{{ route('booking-setup.index') }}" class="row g-2 align-items-center flex-grow-1">
                    <input type="hidden" name="tab" value="companies">
                    <div class="col-md-5">
                        <input type="text" name="company_search" value="{{ request('company_search') }}" class="form-control form-control-sm" placeholder="Search company name, code, phone, email...">
                    </div>
                    <div class="col-md-3">
                        <select name="company_status" class="form-select form-select-sm">
                            <option value="">All Statuses</option>
                            <option value="active" @selected(request('company_status') === 'active')>Active</option>
                            <option value="inactive" @selected(request('company_status') === 'inactive')>Inactive</option>
                        </select>
                    </div>
                    <div class="col-auto">
                        <button type="submit" class="btn btn-sm btn-primary">Filter</button>
                        <a href="{{ route('booking-setup.index', ['tab' => 'companies']) }}" class="btn btn-sm btn-outline-secondary">Reset</a>
                    </div>
                </form>
                @can('create', \App\Modules\Organization\Models\Company::class)
                    <button type="button" class="btn btn-sm btn-success" id="btnAddCompanySetup">
                        <i class="bi bi-plus-lg me-1"></i>Add Company
                    </button>
                @endcan
            </div>
        </div>

        <div class="erp-card overflow-hidden">
            @if ($companies->isEmpty())
                <x-empty-state icon="bi-building" title="No companies found" message="Add a new courier company or adjust your filter." />
            @else
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead>
                        <tr>
                            <th>Company</th>
                            <th>Code</th>
                            <th>Contact</th>
                            <th>Currency / TZ</th>
                            <th>Branches</th>
                            <th>Merchants</th>
                            <th>Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach ($companies as $company)
                            <tr>
                                <td>
                                    <div class="fw-semibold">{{ $company->name }}</div>
                                    <div class="small text-muted">{{ $company->registration_number ?? 'No reg #' }}</div>
                                </td>
                                <td><span class="badge text-bg-light border text-dark font-monospace">{{ $company->code }}</span></td>
                                <td class="small">
                                    <div>{{ $company->phone ?? '—' }}</div>
                                    <div class="text-muted">{{ $company->email ?? '—' }}</div>
                                </td>
                                <td class="small">{{ $company->currency }} &bull; {{ $company->timezone }}</td>
                                <td class="fw-semibold">{{ $company->branches_count }}</td>
                                <td class="fw-semibold">{{ $company->merchants_count }}</td>
                                <td>
                                    <span class="badge {{ $company->status === 'active' ? 'text-bg-success' : 'text-bg-secondary' }}">
                                        {{ ucfirst($company->status) }}
                                    </span>
                                </td>
                                <td class="text-end text-nowrap">
                                    @can('update', $company)
                                        <button type="button"
                                                class="btn btn-sm btn-outline-primary btn-edit-company"
                                                data-company="{{ json_encode($company->only(['id', 'name', 'code', 'phone', 'email', 'website', 'registration_number', 'tax_number', 'currency', 'timezone', 'status', 'address'])) }}">
                                            <i class="bi bi-pencil-square me-1"></i>Edit
                                        </button>
                                    @endcan
                                    @can('delete', $company)
                                        <form action="{{ route('companies.destroy', $company) }}" method="POST" class="d-inline">
                                            @csrf
                                            @method('DELETE')
                                            <input type="hidden" name="redirect_to" value="{{ route('booking-setup.index', ['tab' => 'companies']) }}">
                                            <button type="submit" class="btn btn-sm btn-outline-danger" data-confirm="Archive company {{ $company->name }}?">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </form>
                                    @endcan
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="p-3 border-top">{{ $companies->links() }}</div>
            @endif
        </div>
    @endif

    {{-- BRANCHES TAB --}}
    @if ($activeTab === 'branches' && $canViewBranches)
        <div class="erp-card p-3 mb-3">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                <form method="GET" action="{{ route('booking-setup.index') }}" class="row g-2 align-items-center flex-grow-1">
                    <input type="hidden" name="tab" value="branches">
                    <div class="col-md-3">
                        <input type="text" name="branch_search" value="{{ request('branch_search') }}" class="form-control form-control-sm" placeholder="Search branch name, code, district...">
                    </div>
                    @if ($allCompanies->count() > 1)
                        <div class="col-md-2">
                            <select name="branch_company_id" class="form-select form-select-sm">
                                <option value="">All Companies</option>
                                @foreach ($allCompanies as $comp)
                                    <option value="{{ $comp->id }}" @selected((int) request('branch_company_id') === (int) $comp->id)>{{ $comp->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endif
                    <div class="col-md-2">
                        <select name="branch_type" class="form-select form-select-sm">
                            <option value="">All Types</option>
                            @foreach (\App\Modules\Organization\Models\Branch::TYPES as $key => $label)
                                <option value="{{ $key }}" @selected(request('branch_type') === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <select name="branch_status" class="form-select form-select-sm">
                            <option value="">All Statuses</option>
                            @foreach (\App\Modules\Organization\Models\Branch::OPERATING_STATUSES as $key => $label)
                                <option value="{{ $key }}" @selected(request('branch_status') === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-auto">
                        <button type="submit" class="btn btn-sm btn-primary">Filter</button>
                        <a href="{{ route('booking-setup.index', ['tab' => 'branches']) }}" class="btn btn-sm btn-outline-secondary">Reset</a>
                    </div>
                </form>
                @can('create', \App\Modules\Organization\Models\Branch::class)
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-sm btn-success btn-add-branch-setup" data-default-type="main">
                            <i class="bi bi-plus-lg me-1"></i>Add Origin Branch
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-primary btn-add-branch-setup" data-default-type="delivery">
                            <i class="bi bi-plus-lg me-1"></i>Add Destination Branch
                        </button>
                    </div>
                @endcan
            </div>
        </div>

        <div class="erp-card overflow-hidden">
            @if ($branches->isEmpty())
                <x-empty-state icon="bi-diagram-3" title="No branches found" message="Add a new origin or destination branch to get started." />
            @else
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead>
                        <tr>
                            <th>Branch</th>
                            <th>Company</th>
                            <th>Type</th>
                            <th>Location</th>
                            <th>Contact</th>
                            <th>Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach ($branches as $branch)
                            <tr>
                                <td>
                                    <div class="fw-semibold">
                                        {{ $branch->name }}
                                        @if ($branch->is_head_office)
                                            <span class="badge text-bg-info ms-1">HQ</span>
                                        @endif
                                    </div>
                                    <div class="small text-muted font-monospace">{{ $branch->code }}</div>
                                </td>
                                <td class="small">{{ $branch->company?->name }}</td>
                                <td>
                                    <span class="badge text-bg-light border text-dark">
                                        {{ \App\Modules\Organization\Models\Branch::TYPES[$branch->branch_type] ?? $branch->branch_type }}
                                    </span>
                                </td>
                                <td class="small">{{ trim(collect([$branch->area, $branch->upazila, $branch->district])->filter()->implode(', ')) ?: '—' }}</td>
                                <td class="small">
                                    <div>{{ $branch->phone ?? '—' }}</div>
                                    <div class="text-muted">{{ $branch->email ?? '—' }}</div>
                                </td>
                                <td>
                                    <span class="badge {{ $branch->operating_status === 'active' ? 'text-bg-success' : ($branch->operating_status === 'temporarily_closed' ? 'text-bg-warning' : 'text-bg-secondary') }}">
                                        {{ \App\Modules\Organization\Models\Branch::OPERATING_STATUSES[$branch->operating_status] ?? $branch->operating_status }}
                                    </span>
                                </td>
                                <td class="text-end text-nowrap">
                                    @can('update', $branch)
                                        <button type="button"
                                                class="btn btn-sm btn-outline-primary btn-edit-branch"
                                                data-branch="{{ json_encode($branch->only(['id', 'company_id', 'name', 'code', 'branch_type', 'operating_status', 'phone', 'alternative_phone', 'email', 'division', 'district', 'upazila', 'area', 'address', 'is_head_office'])) }}">
                                            <i class="bi bi-pencil-square me-1"></i>Edit
                                        </button>
                                    @endcan
                                    @can('delete', $branch)
                                        <form action="{{ route('branches.destroy', $branch) }}" method="POST" class="d-inline">
                                            @csrf
                                            @method('DELETE')
                                            <input type="hidden" name="redirect_to" value="{{ route('booking-setup.index', ['tab' => 'branches']) }}">
                                            <button type="submit" class="btn btn-sm btn-outline-danger" data-confirm="Archive branch {{ $branch->name }}?">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </form>
                                    @endcan
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="p-3 border-top">{{ $branches->links() }}</div>
            @endif
        </div>
    @endif

    {{-- MERCHANTS TAB --}}
    @if ($activeTab === 'merchants' && $canViewMerchants)
        <div class="erp-card p-3 mb-3">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                <form method="GET" action="{{ route('booking-setup.index') }}" class="row g-2 align-items-center flex-grow-1">
                    <input type="hidden" name="tab" value="merchants">
                    <div class="col-md-3">
                        <input type="text" name="merchant_search" value="{{ request('merchant_search') }}" class="form-control form-control-sm" placeholder="Search business, code, owner, phone...">
                    </div>
                    @if ($allCompanies->count() > 1)
                        <div class="col-md-2">
                            <select name="merchant_company_id" class="form-select form-select-sm">
                                <option value="">All Companies</option>
                                @foreach ($allCompanies as $comp)
                                    <option value="{{ $comp->id }}" @selected((int) request('merchant_company_id') === (int) $comp->id)>{{ $comp->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endif
                    <div class="col-md-2">
                        <select name="merchant_branch_id" class="form-select form-select-sm">
                            <option value="">All Branches</option>
                            @foreach ($allBranches as $br)
                                <option value="{{ $br->id }}" @selected((int) request('merchant_branch_id') === (int) $br->id)>{{ $br->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <select name="merchant_status" class="form-select form-select-sm">
                            <option value="">All Statuses</option>
                            @foreach (\App\Modules\Merchant\Models\Merchant::STATUSES as $k => $lbl)
                                <option value="{{ $k }}" @selected(request('merchant_status') === $k)>{{ $lbl }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-auto">
                        <button type="submit" class="btn btn-sm btn-primary">Filter</button>
                        <a href="{{ route('booking-setup.index', ['tab' => 'merchants']) }}" class="btn btn-sm btn-outline-secondary">Reset</a>
                    </div>
                </form>
                @can('create', \App\Modules\Merchant\Models\Merchant::class)
                    <button type="button" class="btn btn-sm btn-success" id="btnAddMerchantSetup">
                        <i class="bi bi-plus-lg me-1"></i>Add Merchant
                    </button>
                @endcan
            </div>
        </div>

        <div class="erp-card overflow-hidden">
            @if ($merchants->isEmpty())
                <x-empty-state icon="bi-shop" title="No merchants found" message="Add a merchant partner or adjust your filter." />
            @else
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead>
                        <tr>
                            <th>Merchant</th>
                            <th>Code</th>
                            <th>Company / Branch</th>
                            <th>Rates &amp; Cycle</th>
                            <th>Parcels</th>
                            <th>Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach ($merchants as $merchant)
                            <tr>
                                <td>
                                    <div class="fw-semibold">{{ $merchant->business_name }}</div>
                                    <div class="small text-muted">{{ $merchant->owner_name }} &bull; {{ $merchant->phone }}</div>
                                </td>
                                <td><span class="badge text-bg-light border text-dark font-monospace">{{ $merchant->merchant_code }}</span></td>
                                <td class="small">
                                    <div class="fw-semibold">{{ $merchant->company?->name }}</div>
                                    <div class="text-muted">{{ $merchant->assignedBranch?->name ?? 'Unassigned' }}</div>
                                </td>
                                <td class="small">
                                    <div class="text-capitalize">{{ $merchant->settlement_cycle }} &bull; {{ $merchant->cod_charge_percent }}% COD</div>
                                    @if ($merchant->default_inside_city_charge !== null)
                                        <div class="text-muted">Inside City: {{ $merchant->default_inside_city_charge }}</div>
                                    @endif
                                </td>
                                <td class="fw-semibold">{{ $merchant->parcels_count }}</td>
                                <td>
                                    @php
                                        $badge = match($merchant->status) {
                                            'active' => 'text-bg-success',
                                            'pending' => 'text-bg-warning',
                                            'rejected', 'suspended' => 'text-bg-danger',
                                            default => 'text-bg-secondary',
                                        };
                                    @endphp
                                    <span class="badge {{ $badge }}">{{ ucfirst($merchant->status) }}</span>
                                </td>
                                <td class="text-end text-nowrap">
                                    @if ($merchant->status === 'pending')
                                        @can('approve', $merchant)
                                            <form action="{{ route('merchants.approve', $merchant) }}" method="POST" class="d-inline">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-outline-success" title="Approve">
                                                    <i class="bi bi-check2"></i>
                                                </button>
                                            </form>
                                        @endcan
                                    @endif
                                    @can('update', $merchant)
                                        <button type="button"
                                                class="btn btn-sm btn-outline-primary btn-edit-merchant"
                                                data-merchant="{{ json_encode($merchant->only(['id', 'company_id', 'assigned_branch_id', 'business_name', 'owner_name', 'business_type', 'phone', 'alternative_phone', 'email', 'district_id', 'address', 'settlement_cycle', 'cod_charge_percent', 'return_charge_percent', 'default_inside_city_charge', 'mobile_banking_provider', 'mobile_banking_number', 'status'])) }}">
                                            <i class="bi bi-pencil-square me-1"></i>Edit
                                        </button>
                                    @endcan
                                    @can('delete', $merchant)
                                        <form action="{{ route('merchants.destroy', $merchant) }}" method="POST" class="d-inline">
                                            @csrf
                                            @method('DELETE')
                                            <input type="hidden" name="redirect_to" value="{{ route('booking-setup.index', ['tab' => 'merchants']) }}">
                                            <button type="submit" class="btn btn-sm btn-outline-danger" data-confirm="Archive merchant {{ $merchant->business_name }}?">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </form>
                                    @endcan
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="p-3 border-top">{{ $merchants->links() }}</div>
            @endif
        </div>
    @endif

    {{-- COMPANY ADD / EDIT MODAL --}}
    @if ($canViewCompanies)
        <div class="modal fade" id="setupCompanyModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-lg modal-dialog-centered">
                <div class="modal-content">
                    <form id="setupCompanyForm">
                        <input type="hidden" name="_method" id="setupCompanyMethod" value="POST">
                        <div class="modal-header">
                            <h5 class="modal-title fw-bold" id="setupCompanyModalTitle">Add Company</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <div id="setupCompanyErrors" class="alert alert-danger small d-none"></div>
                            <div class="row g-3">
                                <div class="col-md-8">
                                    <label class="form-label small fw-semibold">Company Name *</label>
                                    <input type="text" name="name" id="scName" class="form-control" required>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small fw-semibold">Company Code *</label>
                                    <input type="text" name="code" id="scCode" class="form-control font-monospace text-uppercase" required>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small fw-semibold">Phone</label>
                                    <input type="text" name="phone" id="scPhone" class="form-control">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small fw-semibold">Email</label>
                                    <input type="email" name="email" id="scEmail" class="form-control">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small fw-semibold">Website</label>
                                    <input type="url" name="website" id="scWebsite" class="form-control" placeholder="https://...">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small fw-semibold">Registration #</label>
                                    <input type="text" name="registration_number" id="scRegNo" class="form-control">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small fw-semibold">Tax / BIN #</label>
                                    <input type="text" name="tax_number" id="scTaxNo" class="form-control">
                                </div>
                                <div class="col-md-2">
                                    <label class="form-label small fw-semibold">Currency *</label>
                                    <input type="text" name="currency" id="scCurrency" class="form-control" value="{{ config('erp.currency', 'BDT') }}" required>
                                </div>
                                <div class="col-md-2">
                                    <label class="form-label small fw-semibold">Status *</label>
                                    <select name="status" id="scStatus" class="form-select" required>
                                        <option value="active">Active</option>
                                        <option value="inactive">Inactive</option>
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small fw-semibold">Timezone *</label>
                                    <input type="text" name="timezone" id="scTimezone" class="form-control" value="{{ config('erp.timezone', 'Asia/Dhaka') }}" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small fw-semibold">Headquarters Address</label>
                                    <input type="text" name="address" id="scAddress" class="form-control">
                                </div>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-primary" id="setupCompanySubmitBtn">Save Company</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endif

    {{-- BRANCH ADD / EDIT MODAL --}}
    @if ($canViewBranches)
        <div class="modal fade" id="setupBranchModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-lg modal-dialog-centered">
                <div class="modal-content">
                    <form id="setupBranchForm">
                        <input type="hidden" name="_method" id="setupBranchMethod" value="POST">
                        <div class="modal-header">
                            <h5 class="modal-title fw-bold" id="setupBranchModalTitle">Add Branch</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <div id="setupBranchErrors" class="alert alert-danger small d-none"></div>
                            <div class="row g-3">
                                <div class="col-md-4">
                                    <label class="form-label small fw-semibold">Company *</label>
                                    <select name="company_id" id="sbCompanyId" class="form-select" required>
                                        @foreach ($allCompanies as $comp)
                                            <option value="{{ $comp->id }}">{{ $comp->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-5">
                                    <label class="form-label small fw-semibold">Branch Name *</label>
                                    <input type="text" name="name" id="sbName" class="form-control" required>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label small fw-semibold">Branch Code *</label>
                                    <input type="text" name="code" id="sbCode" class="form-control font-monospace text-uppercase" required>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small fw-semibold">Branch Type *</label>
                                    <select name="branch_type" id="sbType" class="form-select" required>
                                        @foreach (\App\Modules\Organization\Models\Branch::TYPES as $key => $label)
                                            <option value="{{ $key }}">{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small fw-semibold">Operating Status *</label>
                                    <select name="operating_status" id="sbStatus" class="form-select" required>
                                        @foreach (\App\Modules\Organization\Models\Branch::OPERATING_STATUSES as $key => $label)
                                            <option value="{{ $key }}">{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small fw-semibold">Phone</label>
                                    <input type="text" name="phone" id="sbPhone" class="form-control">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small fw-semibold">Alt. Phone</label>
                                    <input type="text" name="alternative_phone" id="sbAltPhone" class="form-control">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small fw-semibold">Email</label>
                                    <input type="email" name="email" id="sbEmail" class="form-control">
                                </div>
                                <div class="col-md-4 d-flex align-items-end">
                                    <div class="form-check mb-2">
                                        <input type="checkbox" name="is_head_office" id="sbHeadOffice" value="1" class="form-check-input">
                                        <label for="sbHeadOffice" class="form-check-label small fw-semibold">Head Office</label>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label small fw-semibold">Division</label>
                                    <input type="text" name="division" id="sbDivision" class="form-control">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label small fw-semibold">District</label>
                                    <input type="text" name="district" id="sbDistrict" class="form-control">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label small fw-semibold">Upazila</label>
                                    <input type="text" name="upazila" id="sbUpazila" class="form-control">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label small fw-semibold">Area</label>
                                    <input type="text" name="area" id="sbArea" class="form-control">
                                </div>
                                <div class="col-12">
                                    <label class="form-label small fw-semibold">Full Address</label>
                                    <textarea name="address" id="sbAddress" rows="2" class="form-control"></textarea>
                                </div>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-primary" id="setupBranchSubmitBtn">Save Branch</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endif

    {{-- MERCHANT ADD / EDIT MODAL --}}
    @if ($canViewMerchants)
        <div class="modal fade" id="setupMerchantModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-lg modal-dialog-centered">
                <div class="modal-content">
                    <form id="setupMerchantForm">
                        <input type="hidden" name="_method" id="setupMerchantMethod" value="POST">
                        <div class="modal-header">
                            <h5 class="modal-title fw-bold" id="setupMerchantModalTitle">Add Merchant</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <div id="setupMerchantErrors" class="alert alert-danger small d-none"></div>
                            <div class="row g-3">
                                <div class="col-md-4">
                                    <label class="form-label small fw-semibold">Company *</label>
                                    <select name="company_id" id="smCompanyId" class="form-select" required>
                                        @foreach ($allCompanies as $comp)
                                            <option value="{{ $comp->id }}">{{ $comp->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small fw-semibold">Assigned Branch</label>
                                    <select name="assigned_branch_id" id="smBranchId" class="form-select">
                                        <option value="">Auto / Default</option>
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small fw-semibold">Business Type *</label>
                                    <select name="business_type" id="smBusinessType" class="form-select" required>
                                        @foreach (\App\Modules\Merchant\Models\Merchant::BUSINESS_TYPES as $k => $lbl)
                                            <option value="{{ $k }}">{{ $lbl }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small fw-semibold">Business Name *</label>
                                    <input type="text" name="business_name" id="smBusinessName" class="form-control" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small fw-semibold">Owner Name *</label>
                                    <input type="text" name="owner_name" id="smOwnerName" class="form-control" required>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small fw-semibold">Primary Phone *</label>
                                    <input type="text" name="phone" id="smPhone" class="form-control" required>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small fw-semibold">Alt. Phone</label>
                                    <input type="text" name="alternative_phone" id="smAltPhone" class="form-control">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small fw-semibold">Email</label>
                                    <input type="email" name="email" id="smEmail" class="form-control">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small fw-semibold">District</label>
                                    <select name="district_id" id="smDistrictId" class="form-select">
                                        <option value="">Select District</option>
                                        @foreach ($districts as $d)
                                            <option value="{{ $d->id }}">{{ $d->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small fw-semibold">Settlement Cycle *</label>
                                    <select name="settlement_cycle" id="smSettlement" class="form-select" required>
                                        @foreach (\App\Modules\Merchant\Models\Merchant::SETTLEMENT_CYCLES as $k => $lbl)
                                            <option value="{{ $k }}">{{ $lbl }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-4" id="smStatusGroup">
                                    <label class="form-label small fw-semibold">Status</label>
                                    <select name="status" id="smStatus" class="form-select">
                                        @foreach (\App\Modules\Merchant\Models\Merchant::STATUSES as $k => $lbl)
                                            <option value="{{ $k }}">{{ $lbl }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small fw-semibold">COD Charge % *</label>
                                    <input type="number" step="0.01" min="0" max="25" name="cod_charge_percent" id="smCodPct" class="form-control" value="1.00" required>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small fw-semibold">Return Charge % *</label>
                                    <input type="number" step="0.01" min="0" max="100" name="return_charge_percent" id="smRetPct" class="form-control" value="0.00" required>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small fw-semibold">Inside City Rate</label>
                                    <input type="number" step="0.01" min="0" name="default_inside_city_charge" id="smInsideRate" class="form-control" placeholder="Optional">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small fw-semibold">Mobile Banking</label>
                                    <select name="mobile_banking_provider" id="smMfsProvider" class="form-select" required>
                                        <option value="none">None</option>
                                        <option value="bkash">bKash</option>
                                        <option value="nagad">Nagad</option>
                                        <option value="rocket">Rocket</option>
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small fw-semibold">Mobile Wallet Number</label>
                                    <input type="text" name="mobile_banking_number" id="smMfsNumber" class="form-control">
                                </div>
                                <div class="col-12">
                                    <label class="form-label small fw-semibold">Business Pickup Address *</label>
                                    <textarea name="address" id="smAddress" rows="2" class="form-control" required></textarea>
                                </div>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-primary" id="setupMerchantSubmitBtn">Save Merchant</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endif
@endsection

@push('scripts')
@php
    $branchesSetupPayload = $allBranches->map(fn ($b) => [
        'id' => (int) $b->id,
        'company_id' => (int) $b->company_id,
        'name' => $b->name,
        'code' => $b->code,
    ])->values();
@endphp
<script>
document.addEventListener('DOMContentLoaded', () => {
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const branchesList = @json($branchesSetupPayload);

    // Show toast saved across reload if any
    const flashToast = sessionStorage.getItem('booking_setup_toast');
    if (flashToast) {
        sessionStorage.removeItem('booking_setup_toast');
        const container = document.querySelector('.toast-container');
        if (container && typeof bootstrap !== 'undefined') {
            const el = document.createElement('div');
            el.className = 'toast align-items-center text-bg-success border-0';
            el.innerHTML = `<div class="d-flex"><div class="toast-body"></div><button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button></div>`;
            el.querySelector('.toast-body').textContent = flashToast;
            container.appendChild(el);
            new bootstrap.Toast(el, { delay: 4500 }).show();
        }
    }

    function showErrors(errBox, payload) {
        if (!errBox) return;
        const lines = [];
        if (payload?.errors && typeof payload.errors === 'object') {
            Object.values(payload.errors).forEach(arr => {
                if (Array.isArray(arr)) arr.forEach(m => lines.push(m));
            });
        } else if (payload?.message) {
            lines.push(payload.message);
        } else {
            lines.push('Operation failed. Please verify the inputs.');
        }
        errBox.innerHTML = lines.map(l => `<div>${String(l).replace(/</g, '&lt;').replace(/>/g, '&gt;')}</div>`).join('');
        errBox.classList.remove('d-none');
    }

    async function submitSetupForm(form, actionUrl, errBox, tabName) {
        errBox?.classList.add('d-none');
        const btn = form.querySelector('button[type="submit"]');
        const origHtml = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Saving...';

        try {
            const res = await fetch(actionUrl, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
                body: new FormData(form),
            });
            const data = await res.json();
            if (!res.ok) {
                showErrors(errBox, data);
                return;
            }
            if (data.message) {
                sessionStorage.setItem('booking_setup_toast', data.message);
            }
            window.location.href = `{{ route('booking-setup.index') }}?tab=${encodeURIComponent(tabName)}`;
        } catch (err) {
            showErrors(errBox, { message: 'Network error while saving.' });
        } finally {
            btn.disabled = false;
            btn.innerHTML = origHtml;
        }
    }

    // Company Modal
    const companyModalEl = document.getElementById('setupCompanyModal');
    const companyForm = document.getElementById('setupCompanyForm');
    if (companyModalEl && companyForm) {
        const companyModal = bootstrap.Modal.getOrCreateInstance(companyModalEl);
        let companyUrl = `{{ route('companies.store') }}`;

        document.getElementById('btnAddCompanySetup')?.addEventListener('click', () => {
            companyUrl = `{{ route('companies.store') }}`;
            document.getElementById('setupCompanyMethod').value = 'POST';
            document.getElementById('setupCompanyModalTitle').textContent = 'Add New Company';
            document.getElementById('setupCompanySubmitBtn').textContent = 'Save Company';
            document.getElementById('setupCompanyErrors')?.classList.add('d-none');
            companyForm.reset();
            document.getElementById('scCurrency').value = `{{ config('erp.currency', 'BDT') }}`;
            document.getElementById('scTimezone').value = `{{ config('erp.timezone', 'Asia/Dhaka') }}`;
            document.getElementById('scStatus').value = 'active';
            companyModal.show();
        });

        document.querySelectorAll('.btn-edit-company').forEach(btn => {
            btn.addEventListener('click', () => {
                const c = JSON.parse(btn.dataset.company || '{}');
                companyUrl = `{{ url('companies') }}/${c.id}`;
                document.getElementById('setupCompanyMethod').value = 'PUT';
                document.getElementById('setupCompanyModalTitle').textContent = `Edit Company: ${c.name || ''}`;
                document.getElementById('setupCompanySubmitBtn').textContent = 'Update Company';
                document.getElementById('setupCompanyErrors')?.classList.add('d-none');

                document.getElementById('scName').value = c.name || '';
                document.getElementById('scCode').value = c.code || '';
                document.getElementById('scPhone').value = c.phone || '';
                document.getElementById('scEmail').value = c.email || '';
                document.getElementById('scWebsite').value = c.website || '';
                document.getElementById('scRegNo').value = c.registration_number || '';
                document.getElementById('scTaxNo').value = c.tax_number || '';
                document.getElementById('scCurrency').value = c.currency || 'BDT';
                document.getElementById('scTimezone').value = c.timezone || 'Asia/Dhaka';
                document.getElementById('scStatus').value = c.status || 'active';
                document.getElementById('scAddress').value = c.address || '';
                companyModal.show();
            });
        });

        companyForm.addEventListener('submit', (e) => {
            e.preventDefault();
            submitSetupForm(companyForm, companyUrl, document.getElementById('setupCompanyErrors'), 'companies');
        });
    }

    // Branch Modal
    const branchModalEl = document.getElementById('setupBranchModal');
    const branchForm = document.getElementById('setupBranchForm');
    if (branchModalEl && branchForm) {
        const branchModal = bootstrap.Modal.getOrCreateInstance(branchModalEl);
        let branchUrl = `{{ route('branches.store') }}`;

        document.querySelectorAll('.btn-add-branch-setup').forEach(btn => {
            btn.addEventListener('click', () => {
                const defType = btn.dataset.defaultType || 'main';
                branchUrl = `{{ route('branches.store') }}`;
                document.getElementById('setupBranchMethod').value = 'POST';
                document.getElementById('setupBranchModalTitle').textContent = defType === 'delivery'
                    ? 'Add Destination Branch'
                    : 'Add Origin Branch';
                document.getElementById('setupBranchSubmitBtn').textContent = 'Save Branch';
                document.getElementById('setupBranchErrors')?.classList.add('d-none');
                branchForm.reset();
                document.getElementById('sbType').value = defType;
                document.getElementById('sbStatus').value = 'active';
                branchModal.show();
            });
        });

        document.querySelectorAll('.btn-edit-branch').forEach(btn => {
            btn.addEventListener('click', () => {
                const b = JSON.parse(btn.dataset.branch || '{}');
                branchUrl = `{{ url('branches') }}/${b.id}`;
                document.getElementById('setupBranchMethod').value = 'PUT';
                document.getElementById('setupBranchModalTitle').textContent = `Edit Branch: ${b.name || ''}`;
                document.getElementById('setupBranchSubmitBtn').textContent = 'Update Branch';
                document.getElementById('setupBranchErrors')?.classList.add('d-none');

                document.getElementById('sbCompanyId').value = String(b.company_id || '');
                document.getElementById('sbName').value = b.name || '';
                document.getElementById('sbCode').value = b.code || '';
                document.getElementById('sbType').value = b.branch_type || 'main';
                document.getElementById('sbStatus').value = b.operating_status || 'active';
                document.getElementById('sbPhone').value = b.phone || '';
                document.getElementById('sbAltPhone').value = b.alternative_phone || '';
                document.getElementById('sbEmail').value = b.email || '';
                document.getElementById('sbDivision').value = b.division || '';
                document.getElementById('sbDistrict').value = b.district || '';
                document.getElementById('sbUpazila').value = b.upazila || '';
                document.getElementById('sbArea').value = b.area || '';
                document.getElementById('sbAddress').value = b.address || '';
                document.getElementById('sbHeadOffice').checked = Boolean(b.is_head_office);
                branchModal.show();
            });
        });

        branchForm.addEventListener('submit', (e) => {
            e.preventDefault();
            submitSetupForm(branchForm, branchUrl, document.getElementById('setupBranchErrors'), 'branches');
        });
    }

    // Merchant Modal
    const merchantModalEl = document.getElementById('setupMerchantModal');
    const merchantForm = document.getElementById('setupMerchantForm');
    if (merchantModalEl && merchantForm) {
        const merchantModal = bootstrap.Modal.getOrCreateInstance(merchantModalEl);
        let merchantUrl = `{{ route('merchants.store') }}`;

        function populateMerchantBranches(companyId, selectedBranchId = '') {
            const brSel = document.getElementById('smBranchId');
            if (!brSel) return;
            const cid = parseInt(companyId || '0', 10);
            brSel.innerHTML = '<option value="">Auto / Default</option>';
            branchesList.filter(b => b.company_id === cid).forEach(b => {
                const opt = document.createElement('option');
                opt.value = String(b.id);
                opt.textContent = `${b.name} (${b.code})`;
                brSel.appendChild(opt);
            });
            if (selectedBranchId) {
                brSel.value = String(selectedBranchId);
            }
        }

        document.getElementById('smCompanyId')?.addEventListener('change', (e) => {
            populateMerchantBranches(e.target.value);
        });

        document.getElementById('btnAddMerchantSetup')?.addEventListener('click', () => {
            merchantUrl = `{{ route('merchants.store') }}`;
            document.getElementById('setupMerchantMethod').value = 'POST';
            document.getElementById('setupMerchantModalTitle').textContent = 'Add New Merchant';
            document.getElementById('setupMerchantSubmitBtn').textContent = 'Save Merchant';
            document.getElementById('setupMerchantErrors')?.classList.add('d-none');
            merchantForm.reset();
            const compEl = document.getElementById('smCompanyId');
            compEl.disabled = false;
            populateMerchantBranches(compEl.value);
            document.getElementById('smBusinessType').value = 'ecommerce';
            document.getElementById('smSettlement').value = 'weekly';
            document.getElementById('smCodPct').value = '1.00';
            document.getElementById('smRetPct').value = '0.00';
            document.getElementById('smMfsProvider').value = 'none';
            document.getElementById('smStatusGroup').classList.add('d-none');
            merchantModal.show();
        });

        document.querySelectorAll('.btn-edit-merchant').forEach(btn => {
            btn.addEventListener('click', () => {
                const m = JSON.parse(btn.dataset.merchant || '{}');
                merchantUrl = `{{ url('merchants') }}/${m.id}`;
                document.getElementById('setupMerchantMethod').value = 'PUT';
                document.getElementById('setupMerchantModalTitle').textContent = `Edit Merchant: ${m.business_name || ''}`;
                document.getElementById('setupMerchantSubmitBtn').textContent = 'Update Merchant';
                document.getElementById('setupMerchantErrors')?.classList.add('d-none');

                const compEl = document.getElementById('smCompanyId');
                compEl.value = String(m.company_id || '');
                compEl.disabled = true;
                populateMerchantBranches(m.company_id, m.assigned_branch_id || '');

                document.getElementById('smBusinessType').value = m.business_type || 'ecommerce';
                document.getElementById('smBusinessName').value = m.business_name || '';
                document.getElementById('smOwnerName').value = m.owner_name || '';
                document.getElementById('smPhone').value = m.phone || '';
                document.getElementById('smAltPhone').value = m.alternative_phone || '';
                document.getElementById('smEmail').value = m.email || '';
                document.getElementById('smDistrictId').value = m.district_id ? String(m.district_id) : '';
                document.getElementById('smSettlement').value = m.settlement_cycle || 'weekly';
                document.getElementById('smCodPct').value = m.cod_charge_percent ?? '1.00';
                document.getElementById('smRetPct').value = m.return_charge_percent ?? '0.00';
                document.getElementById('smInsideRate').value = m.default_inside_city_charge ?? '';
                document.getElementById('smMfsProvider').value = m.mobile_banking_provider || 'none';
                document.getElementById('smMfsNumber').value = m.mobile_banking_number || '';
                document.getElementById('smAddress').value = m.address || '';
                document.getElementById('smStatusGroup').classList.remove('d-none');
                document.getElementById('smStatus').value = m.status || 'active';
                merchantModal.show();
            });
        });

        merchantForm.addEventListener('submit', (e) => {
            e.preventDefault();
            submitSetupForm(merchantForm, merchantUrl, document.getElementById('setupMerchantErrors'), 'merchants');
        });
    }
});
</script>
@endpush
