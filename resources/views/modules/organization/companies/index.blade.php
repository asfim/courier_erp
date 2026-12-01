@extends('layouts.app')

@section('title', 'Companies')
@section('page_title', 'Company Management')
@section('page_subtitle', 'Manage registered courier companies, legal codes, currencies, and branch hierarchies.')

@section('breadcrumbs')
    <li class="breadcrumb-item active">Companies</li>
@endsection

@section('page_actions')
    @can('create', \App\Modules\Organization\Models\Company::class)
        <a href="{{ route('companies.create') }}" class="btn btn-primary btn-sm">
            <i class="bi bi-plus-lg me-1"></i>New Company
        </a>
    @endcan
@endsection

@section('content')
    <div class="erp-card p-3 mb-3">
        <form method="GET" action="{{ route('companies.index') }}" class="row g-2 align-items-center">
            <div class="col-md-5">
                <input type="text" name="search" value="{{ request('search') }}" class="form-control form-control-sm" placeholder="Search by company name, code, or email...">
            </div>
            <div class="col-md-3">
                <select name="status" class="form-select form-select-sm">
                    <option value="">All Statuses</option>
                    <option value="active" @selected(request('status') === 'active')>Active</option>
                    <option value="inactive" @selected(request('status') === 'inactive')>Inactive</option>
                </select>
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-sm btn-primary">Filter</button>
                <a href="{{ route('companies.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>

    <div class="erp-card overflow-hidden">
        @if ($companies->isEmpty())
            <x-empty-state icon="bi-building" title="No companies found" message="Create your primary courier company to get started." />
        @else
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                    <tr>
                        <th>Company</th>
                        <th>Code</th>
                        <th>Contact</th>
                        <th>Branches</th>
                        <th>Users</th>
                        <th>Status</th>
                        <th class="text-end">Actions</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($companies as $company)
                        <tr>
                            <td>
                                <div class="fw-semibold">{{ $company->name }}</div>
                                <div class="small text-muted">{{ $company->registration_number ?? 'No reg #' }} &bull; {{ $company->currency }}</div>
                            </td>
                            <td><span class="badge text-bg-light border text-dark font-monospace">{{ $company->code }}</span></td>
                            <td class="small">
                                <div>{{ $company->phone ?? '—' }}</div>
                                <div class="text-muted">{{ $company->email ?? '—' }}</div>
                            </td>
                            <td class="fw-semibold">{{ $company->branches_count }}</td>
                            <td class="fw-semibold">{{ $company->users_count }}</td>
                            <td>
                                <span class="badge {{ $company->status === 'active' ? 'text-bg-success' : 'text-bg-secondary' }}">
                                    {{ ucfirst($company->status) }}
                                </span>
                            </td>
                            <td class="text-end">
                                <a href="{{ route('companies.show', $company) }}" class="btn btn-sm btn-outline-secondary">View</a>
                                @can('update', $company)
                                    <a href="{{ route('companies.edit', $company) }}" class="btn btn-sm btn-outline-primary">Edit</a>
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="p-3 border-top">
                {{ $companies->links() }}
            </div>
        @endif
    </div>
@endsection
