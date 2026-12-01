@extends('layouts.app')

@section('title', 'Merchants')
@section('page_title', 'Merchant Management')
@section('page_subtitle', 'Onboard e-commerce sellers, configure settlement cycles, and approve merchant portals.')

@section('breadcrumbs')
    <li class="breadcrumb-item active">Merchants</li>
@endsection

@section('page_actions')
    @can('create', \App\Modules\Merchant\Models\Merchant::class)
        <a href="{{ route('merchants.create') }}" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg me-1"></i>Register Merchant</a>
    @endcan
@endsection

@section('content')
    <div class="erp-card p-3 mb-3">
        <form method="GET" action="{{ route('merchants.index') }}" class="row g-2 align-items-center">
            <div class="col-md-4">
                <input type="text" name="search" value="{{ request('search') }}" class="form-control form-control-sm" placeholder="Search business name, code, owner, phone...">
            </div>
            <div class="col-md-3">
                <select name="branch_id" class="form-select form-select-sm">
                    <option value="">All Branches</option>
                    @foreach ($branches as $br)
                        <option value="{{ $br->id }}" @selected((int) request('branch_id') === (int) $br->id)>{{ $br->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <select name="status" class="form-select form-select-sm">
                    <option value="">All Statuses</option>
                    @foreach (\App\Modules\Merchant\Models\Merchant::STATUSES as $k => $lbl)
                        <option value="{{ $k }}" @selected(request('status') === $k)>{{ $lbl }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-sm btn-primary">Filter</button>
                <a href="{{ route('merchants.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>

    <div class="erp-card overflow-hidden">
        @if ($merchants->isEmpty())
            <x-empty-state icon="bi-shop" title="No merchants found" message="Register your first merchant partner to start booking parcels." />
        @else
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead><tr><th>Merchant</th><th>Code</th><th>Assigned Branch</th><th>Settlement</th><th>Parcels</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
                    <tbody>
                    @foreach ($merchants as $merchant)
                        <tr>
                            <td>
                                <div class="fw-semibold">{{ $merchant->business_name }}</div>
                                <div class="small text-muted">{{ $merchant->owner_name }} &bull; {{ $merchant->phone }}</div>
                            </td>
                            <td><span class="badge text-bg-light border text-dark font-monospace">{{ $merchant->merchant_code }}</span></td>
                            <td class="small">{{ $merchant->assignedBranch?->name ?? 'Unassigned' }}</td>
                            <td class="small text-capitalize">{{ $merchant->settlement_cycle }} ({{ $merchant->cod_charge_percent }}% COD)</td>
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
                            <td class="text-end">
                                <a href="{{ route('merchants.show', $merchant) }}" class="btn btn-sm btn-outline-secondary">View</a>
                                @can('update', $merchant)
                                    <a href="{{ route('merchants.edit', $merchant) }}" class="btn btn-sm btn-outline-primary">Edit</a>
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
@endsection
