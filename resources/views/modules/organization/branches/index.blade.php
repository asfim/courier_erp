@extends('layouts.app')

@section('title', 'Branches')
@section('page_title', 'Branch Management')
@section('page_subtitle', 'Main, Regional, Delivery, Pickup, and Franchise branches within your authorized scope.')

@section('breadcrumbs')
    <li class="breadcrumb-item active">Branches</li>
@endsection

@section('page_actions')
    @can('create', \App\Modules\Organization\Models\Branch::class)
        <a href="{{ route('branches.create') }}" class="btn btn-primary btn-sm">
            <i class="bi bi-plus-lg me-1"></i>New Branch
        </a>
    @endcan
@endsection

@section('content')
    <div class="erp-card p-3 mb-3">
        <form method="GET" action="{{ route('branches.index') }}" class="row g-2 align-items-center">
            <div class="col-md-4">
                <input type="text" name="search" value="{{ request('search') }}" class="form-control form-control-sm" placeholder="Search branch name, code, district, area...">
            </div>
            @if ($companies->count() > 1)
                <div class="col-md-2">
                    <select name="company_id" class="form-select form-select-sm">
                        <option value="">All Companies</option>
                        @foreach ($companies as $comp)
                            <option value="{{ $comp->id }}" @selected((int) request('company_id') === (int) $comp->id)>{{ $comp->name }}</option>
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
                <select name="operating_status" class="form-select form-select-sm">
                    <option value="">All Statuses</option>
                    @foreach (\App\Modules\Organization\Models\Branch::OPERATING_STATUSES as $key => $label)
                        <option value="{{ $key }}" @selected(request('operating_status') === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-sm btn-primary">Filter</button>
                <a href="{{ route('branches.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>

    <div class="erp-card overflow-hidden">
        @if ($branches->isEmpty())
            <x-empty-state icon="bi-diagram-3" title="No authorized branches found" message="Try broadening your search filters or create a branch." />
        @else
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                    <tr>
                        <th>Branch</th>
                        <th>Type</th>
                        <th>Location</th>
                        <th>Manager</th>
                        <th>Staff</th>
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
                                <div class="small text-muted font-monospace">{{ $branch->code }} &bull; {{ $branch->company?->code }}</div>
                            </td>
                            <td><span class="badge text-bg-light border text-dark">{{ \App\Modules\Organization\Models\Branch::TYPES[$branch->branch_type] ?? $branch->branch_type }}</span></td>
                            <td class="small">{{ trim(collect([$branch->area, $branch->upazila, $branch->district])->filter()->implode(', ')) ?: '—' }}</td>
                            <td class="small">{{ $branch->manager?->name ?? 'Unassigned' }}</td>
                            <td class="fw-semibold">{{ $branch->primary_users_count }}</td>
                            <td>
                                <span class="badge {{ $branch->operating_status === 'active' ? 'text-bg-success' : ($branch->operating_status === 'temporarily_closed' ? 'text-bg-warning' : 'text-bg-secondary') }}">
                                    {{ \App\Modules\Organization\Models\Branch::OPERATING_STATUSES[$branch->operating_status] ?? $branch->operating_status }}
                                </span>
                            </td>
                            <td class="text-end">
                                <a href="{{ route('branches.show', $branch) }}" class="btn btn-sm btn-outline-secondary">View</a>
                                @can('update', $branch)
                                    <a href="{{ route('branches.edit', $branch) }}" class="btn btn-sm btn-outline-primary">Edit</a>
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
@endsection
