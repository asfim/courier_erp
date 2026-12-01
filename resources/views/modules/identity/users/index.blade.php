@extends('layouts.app')

@section('title', 'Users & Staff')
@section('page_title', 'Users & Access Management')
@section('page_subtitle', 'Manage employee accounts, role assignments, branch access, and user-level overrides.')

@section('breadcrumbs')
    <li class="breadcrumb-item active">Users</li>
@endsection

@section('page_actions')
    @can('create', \App\Models\User::class)
        <a href="{{ route('users.create') }}" class="btn btn-primary btn-sm"><i class="bi bi-person-plus me-1"></i>New User / Invite</a>
    @endcan
@endsection

@section('content')
    <div class="erp-card p-3 mb-3">
        <form method="GET" action="{{ route('users.index') }}" class="row g-2 align-items-center">
            <div class="col-md-4">
                <input type="text" name="search" value="{{ request('search') }}" class="form-control form-control-sm" placeholder="Search name, email, phone, employee code...">
            </div>
            <div class="col-md-2">
                <select name="role" class="form-select form-select-sm">
                    <option value="">All Roles</option>
                    @foreach ($roles as $r)
                        <option value="{{ $r->name }}" @selected(request('role') === $r->name)>{{ $r->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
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
                    @foreach (['active', 'inactive', 'suspended', 'locked'] as $st)
                        <option value="{{ $st }}" @selected(request('status') === $st)>{{ ucfirst($st) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-sm btn-primary">Filter</button>
                <a href="{{ route('users.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>

    <div class="erp-card overflow-hidden">
        @if ($users->isEmpty())
            <x-empty-state icon="bi-people" title="No users found" />
        @else
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead><tr><th>User</th><th>Role</th><th>Primary Branch</th><th>2FA</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
                    <tbody>
                    @foreach ($users as $item)
                        <tr>
                            <td>
                                <div class="fw-semibold">{{ $item->name }}</div>
                                <div class="small text-muted">{{ $item->email }} @if($item->employee_code) &bull; {{ $item->employee_code }} @endif</div>
                            </td>
                            <td><span class="badge text-bg-primary-subtle text-primary border border-primary-subtle">{{ $item->primaryRoleName() }}</span></td>
                            <td class="small">{{ $item->primaryBranch?->name ?? 'Global / Company' }}</td>
                            <td>
                                @if ($item->two_factor_enabled)
                                    <span class="badge text-bg-success"><i class="bi bi-shield-check"></i> On</span>
                                @else
                                    <span class="badge text-bg-light border text-muted">Off</span>
                                @endif
                            </td>
                            <td>
                                @php
                                    $stClass = $item->isLocked() ? 'text-bg-danger' : ($item->status === 'active' ? 'text-bg-success' : 'text-bg-secondary');
                                @endphp
                                <span class="badge {{ $stClass }}">{{ $item->isLocked() ? 'Locked' : ucfirst($item->status) }}</span>
                            </td>
                            <td class="text-end">
                                <a href="{{ route('users.show', $item) }}" class="btn btn-sm btn-outline-secondary">View</a>
                                @can('update', $item)
                                    <a href="{{ route('users.edit', $item) }}" class="btn btn-sm btn-outline-primary">Edit</a>
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="p-3 border-top">{{ $users->links() }}</div>
        @endif
    </div>
@endsection
