@extends('layouts.app')

@section('title', 'Edit User')
@section('page_title', 'Edit User: '.$targetUser->name)

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('users.index') }}">Users</a></li>
    <li class="breadcrumb-item active">Edit</li>
@endsection

@section('content')
    @php
        $assignedBranchIds = $targetUser->branches->pluck('id')->all();
        $directPermissions = $targetUser->getDirectPermissions()->pluck('name')->all();
        $currentRole = $targetUser->getRoleNames()->first();
    @endphp
    <div class="erp-card p-4">
        <form action="{{ route('users.update', $targetUser) }}" method="POST" data-loading>
            @csrf @method('PUT')
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Full Name *</label>
                    <input type="text" name="name" class="form-control" value="{{ old('name', $targetUser->name) }}" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Email *</label>
                    <input type="email" name="email" class="form-control" value="{{ old('email', $targetUser->email) }}" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Phone</label>
                    <input type="text" name="phone" class="form-control" value="{{ old('phone', $targetUser->phone) }}">
                </div>

                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Role *</label>
                    <select name="role" class="form-select" required>
                        @foreach ($roles as $role)
                            <option value="{{ $role->name }}" @selected(old('role', $currentRole) === $role->name)>{{ $role->display_name ?? $role->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">User Type *</label>
                    <select name="user_type" class="form-select" required>
                        @foreach (['staff' => 'Staff / Employee', 'super_admin' => 'Super Admin', 'merchant' => 'Merchant', 'customer' => 'Customer', 'franchise' => 'Franchise Owner'] as $val => $lbl)
                            <option value="{{ $val }}" @selected(old('user_type', $targetUser->user_type) === $val)>{{ $lbl }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Employee Code</label>
                    <input type="text" name="employee_code" class="form-control font-monospace" value="{{ old('employee_code', $targetUser->employee_code) }}">
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Status *</label>
                    <select name="status" class="form-select" required>
                        @foreach (['active', 'inactive', 'suspended', 'locked'] as $st)
                            <option value="{{ $st }}" @selected(old('status', $targetUser->status) === $st)>{{ ucfirst($st) }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Company</label>
                    <select name="company_id" class="form-select">
                        @foreach ($companies as $comp)
                            <option value="{{ $comp->id }}" @selected((int) old('company_id', $targetUser->company_id) === (int) $comp->id)>{{ $comp->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Primary Branch</label>
                    <select name="primary_branch_id" class="form-select">
                        <option value="">— None / Company-Wide —</option>
                        @foreach ($branches as $br)
                            <option value="{{ $br->id }}" @selected((int) old('primary_branch_id', $targetUser->primary_branch_id) === (int) $br->id)>{{ $br->name }} ({{ $br->code }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Department</label>
                    <select name="department_id" class="form-select">
                        <option value="">— Optional —</option>
                        @foreach ($departments as $dept)
                            <option value="{{ $dept->id }}" @selected((int) old('department_id', $targetUser->department_id) === (int) $dept->id)>{{ $dept->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-12">
                    <label class="form-label small fw-semibold">Authorized Branches</label>
                    <div class="row g-2 p-2 border rounded bg-light">
                        @foreach ($branches as $br)
                            <div class="col-sm-6 col-md-4">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="branch_ids[]" value="{{ $br->id }}" id="ubr_{{ $br->id }}" @checked(in_array($br->id, old('branch_ids', $assignedBranchIds)))>
                                    <label class="form-check-label small" for="ubr_{{ $br->id }}">{{ $br->name }} ({{ $br->code }})</label>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>

                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Reset Password (Optional)</label>
                    <input type="password" name="password" class="form-control" minlength="8" placeholder="Leave blank to keep current">
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Confirm New Password</label>
                    <input type="password" name="password_confirmation" class="form-control">
                </div>
                <div class="col-md-4 d-flex align-items-end">
                    <div class="form-check mb-2">
                        <input class="form-check-input" type="checkbox" name="force_password_change" id="fpc" value="1" @checked(old('force_password_change', $targetUser->force_password_change))>
                        <label class="form-check-label small" for="fpc">Force password change on next login</label>
                    </div>
                </div>

                @can('roles.assign')
                    <div class="col-12 mt-3">
                        <label class="form-label small fw-semibold">Direct User-Specific Permissions (Overrides / Grants)</label>
                        <div class="row g-2" style="max-height: 260px; overflow-y: auto;">
                            @foreach ($groupedPermissions as $module => $perms)
                                <div class="col-md-4">
                                    <div class="border rounded p-2 bg-light h-100">
                                        <div class="fw-bold small text-uppercase text-primary mb-1">{{ str_replace('_', ' ', $module) }}</div>
                                        @foreach ($perms as $perm)
                                            <div class="form-check form-check-inline">
                                                <input class="form-check-input" type="checkbox" name="permissions[]" value="{{ $perm->name }}" id="up_{{ $perm->id }}" @checked(in_array($perm->name, old('permissions', $directPermissions)))>
                                                <label class="form-check-label small" for="up_{{ $perm->id }}">{{ $perm->action }}</label>
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endcan
            </div>

            <div class="mt-4 d-flex gap-2">
                <button type="submit" class="btn btn-primary">Save Changes</button>
                <a href="{{ route('users.show', $targetUser) }}" class="btn btn-outline-secondary">Cancel</a>
            </div>
        </form>
    </div>
@endsection
