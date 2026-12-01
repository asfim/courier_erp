@extends('layouts.app')

@section('title', 'Departments')
@section('page_title', 'Departments')
@section('page_subtitle', 'Manage company and branch operational departments.')

@section('breadcrumbs')
    <li class="breadcrumb-item active">Departments</li>
@endsection

@section('page_actions')
    @can('create', \App\Modules\Organization\Models\Department::class)
        <a href="{{ route('departments.create') }}" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg me-1"></i>New Department</a>
    @endcan
@endsection

@section('content')
    <div class="erp-card overflow-hidden">
        @if ($departments->isEmpty())
            <x-empty-state icon="bi-collection" title="No departments found" />
        @else
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead><tr><th>Department</th><th>Code</th><th>Company</th><th>Branch</th><th>Users</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
                    <tbody>
                    @foreach ($departments as $department)
                        <tr>
                            <td class="fw-semibold">{{ $department->name }}</td>
                            <td><span class="badge text-bg-light border text-dark font-monospace">{{ $department->code }}</span></td>
                            <td class="small">{{ $department->company?->name }}</td>
                            <td class="small">{{ $department->branch?->name ?? 'Company-Wide' }}</td>
                            <td class="fw-semibold">{{ $department->users_count }}</td>
                            <td><span class="badge {{ $department->status === 'active' ? 'text-bg-success' : 'text-bg-secondary' }}">{{ ucfirst($department->status) }}</span></td>
                            <td class="text-end">
                                @can('update', $department)
                                    <a href="{{ route('departments.edit', $department) }}" class="btn btn-sm btn-outline-primary">Edit</a>
                                @endcan
                                @can('delete', $department)
                                    <form action="{{ route('departments.destroy', $department) }}" method="POST" class="d-inline">
                                        @csrf @method('DELETE')
                                        <button type="button" class="btn btn-sm btn-outline-danger" data-confirm="Archive department {{ $department->name }}?">Delete</button>
                                    </form>
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="p-3 border-top">{{ $departments->links() }}</div>
        @endif
    </div>
@endsection
