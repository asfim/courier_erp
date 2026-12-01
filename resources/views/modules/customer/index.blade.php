@extends('layouts.app')

@section('title', 'Customers')
@section('page_title', 'Customer Directory')
@section('page_subtitle', 'Manage recipient profiles, saved delivery address books, and parcel history.')

@section('breadcrumbs')
    <li class="breadcrumb-item active">Customers</li>
@endsection

@section('page_actions')
    @can('create', \App\Modules\Customer\Models\Customer::class)
        <a href="{{ route('customers.create') }}" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg me-1"></i>New Customer</a>
    @endcan
@endsection

@section('content')
    <div class="erp-card p-3 mb-3">
        <form method="GET" action="{{ route('customers.index') }}" class="row g-2 align-items-center">
            <div class="col-md-5">
                <input type="text" name="search" value="{{ request('search') }}" class="form-control form-control-sm" placeholder="Search name, phone, or customer code...">
            </div>
            <div class="col-md-3">
                <select name="status" class="form-select form-select-sm">
                    <option value="">All Statuses</option>
                    @foreach (['active', 'inactive', 'blocked'] as $st)
                        <option value="{{ $st }}" @selected(request('status') === $st)>{{ ucfirst($st) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-sm btn-primary">Filter</button>
                <a href="{{ route('customers.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>

    <div class="erp-card overflow-hidden">
        @if ($customers->isEmpty())
            <x-empty-state icon="bi-person-lines-fill" title="No customers found" message="Customers are automatically added when booking parcels or can be created manually." />
        @else
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead><tr><th>Customer</th><th>Code</th><th>Phone</th><th>Branch</th><th>Parcels</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
                    <tbody>
                    @foreach ($customers as $customer)
                        <tr>
                            <td>
                                <div class="fw-semibold">{{ $customer->name }}</div>
                                <div class="small text-muted">{{ $customer->email ?? '—' }}</div>
                            </td>
                            <td><span class="badge text-bg-light border text-dark font-monospace">{{ $customer->customer_code }}</span></td>
                            <td class="small">{{ $customer->phone }}</td>
                            <td class="small">{{ $customer->branch?->name ?? 'General' }}</td>
                            <td class="fw-semibold">{{ $customer->parcels_count }}</td>
                            <td><span class="badge {{ $customer->status === 'active' ? 'text-bg-success' : 'text-bg-secondary' }}">{{ ucfirst($customer->status) }}</span></td>
                            <td class="text-end">
                                <a href="{{ route('customers.show', $customer) }}" class="btn btn-sm btn-outline-secondary">View</a>
                                @can('update', $customer)
                                    <a href="{{ route('customers.edit', $customer) }}" class="btn btn-sm btn-outline-primary">Edit</a>
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="p-3 border-top">{{ $customers->links() }}</div>
        @endif
    </div>
@endsection
