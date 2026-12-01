@extends('layouts.app')

@section('title', 'Roles & Permissions')
@section('page_title', 'Roles & Permission Matrix')
@section('page_subtitle', 'Configure role-based access control across all 16 enterprise logistics roles.')

@section('breadcrumbs')
    <li class="breadcrumb-item active">Roles &amp; Permissions</li>
@endsection

@section('page_actions')
    @can('create', \App\Modules\Identity\Models\Role::class)
        <a href="{{ route('roles.create') }}" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg me-1"></i>New Custom Role</a>
    @endcan
@endsection

@section('content')
    <div class="erp-card overflow-hidden">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead><tr><th>Role</th><th>Scope Level</th><th>Permissions</th><th>Assigned Users</th><th>Type</th><th class="text-end">Actions</th></tr></thead>
                <tbody>
                @foreach ($roles as $role)
                    <tr>
                        <td>
                            <div class="fw-semibold">{{ $role->display_name ?? $role->name }}</div>
                            <div class="small text-muted">{{ $role->description }}</div>
                        </td>
                        <td><span class="badge text-bg-light border text-dark text-uppercase">{{ str_replace('_', ' ', $role->scope_level) }}</span></td>
                        <td class="fw-semibold">{{ $role->permissions_count }}</td>
                        <td class="fw-semibold">{{ $role->users_count }}</td>
                        <td>{!! $role->is_system ? '<span class="badge text-bg-info">System</span>' : '<span class="badge text-bg-secondary">Custom</span>' !!}</td>
                        <td class="text-end">
                            @can('update', $role)
                                <a href="{{ route('roles.edit', $role) }}" class="btn btn-sm btn-outline-primary">Configure Permissions</a>
                            @endcan
                            @can('delete', $role)
                                <form action="{{ route('roles.destroy', $role) }}" method="POST" class="d-inline">
                                    @csrf @method('DELETE')
                                    <button type="button" class="btn btn-sm btn-outline-danger" data-confirm="Delete custom role {{ $role->name }}?">Delete</button>
                                </form>
                            @endcan
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endsection
