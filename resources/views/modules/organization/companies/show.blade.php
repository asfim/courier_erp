@extends('layouts.app')

@section('title', $company->name)
@section('page_title', $company->name)
@section('page_subtitle', 'Code: '.$company->code.' • Currency: '.$company->currency.' • Timezone: '.$company->timezone)

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('companies.index') }}">Companies</a></li>
    <li class="breadcrumb-item active">{{ $company->code }}</li>
@endsection

@section('page_actions')
    @can('update', $company)
        <a href="{{ route('companies.edit', $company) }}" class="btn btn-sm btn-primary">Edit Company</a>
    @endcan
    @can('delete', $company)
        <form action="{{ route('companies.destroy', $company) }}" method="POST" class="d-inline">
            @csrf
            @method('DELETE')
            <button type="button" class="btn btn-sm btn-outline-danger" data-confirm="Archive company {{ $company->name }}?">Archive</button>
        </form>
    @endcan
@endsection

@section('content')
    <div class="row g-3 mb-4">
        <div class="col-md-4"><div class="kpi-card"><div class="kpi-label">Branches</div><div class="kpi-value mt-1">{{ $company->branches_count }}</div></div></div>
        <div class="col-md-4"><div class="kpi-card"><div class="kpi-label">Departments</div><div class="kpi-value mt-1">{{ $company->departments_count }}</div></div></div>
        <div class="col-md-4"><div class="kpi-card"><div class="kpi-label">Users</div><div class="kpi-value mt-1">{{ $company->users_count }}</div></div></div>
    </div>

    <div class="erp-card p-4 mb-4">
        <h6 class="fw-bold mb-3">Company Profile</h6>
        <div class="row g-3 small">
            <div class="col-md-4"><span class="text-muted d-block">Phone</span><strong>{{ $company->phone ?? '—' }}</strong></div>
            <div class="col-md-4"><span class="text-muted d-block">Email</span><strong>{{ $company->email ?? '—' }}</strong></div>
            <div class="col-md-4"><span class="text-muted d-block">Registration / Tax</span><strong>{{ $company->registration_number ?? '—' }} / {{ $company->tax_number ?? '—' }}</strong></div>
            <div class="col-12"><span class="text-muted d-block">Address</span><strong>{{ $company->address ?? '—' }}</strong></div>
        </div>
    </div>

    <div class="erp-card overflow-hidden">
        <div class="p-3 border-bottom d-flex justify-content-between align-items-center">
            <h6 class="fw-bold mb-0">Company Branches</h6>
            @can('create', \App\Modules\Organization\Models\Branch::class)
                <a href="{{ route('branches.create') }}" class="btn btn-sm btn-outline-primary">Add Branch</a>
            @endcan
        </div>
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead><tr><th>Branch</th><th>Type</th><th>Manager</th><th>District</th><th>Status</th></tr></thead>
                <tbody>
                @forelse ($branches as $branch)
                    <tr>
                        <td><a href="{{ route('branches.show', $branch) }}" class="fw-semibold text-decoration-none">{{ $branch->name }}</a> <span class="text-muted small">({{ $branch->code }})</span></td>
                        <td><span class="badge text-bg-light border text-dark">{{ \App\Modules\Organization\Models\Branch::TYPES[$branch->branch_type] ?? $branch->branch_type }}</span></td>
                        <td class="small">{{ $branch->manager?->name ?? 'Unassigned' }}</td>
                        <td class="small">{{ $branch->district ?? '—' }}</td>
                        <td><span class="badge {{ $branch->operating_status === 'active' ? 'text-bg-success' : 'text-bg-secondary' }}">{{ ucfirst(str_replace('_', ' ', $branch->operating_status)) }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center text-muted py-3">No branches yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-3 border-top">{{ $branches->links() }}</div>
    </div>
@endsection
