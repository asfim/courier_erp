@extends('layouts.app')

@section('title', 'Create User')
@section('page_title', 'Create or Invite User')

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('users.index') }}">Users</a></li>
    <li class="breadcrumb-item active">Create</li>
@endsection

@section('content')
    <div class="erp-card p-4">
        <form action="{{ route('users.store') }}" method="POST" data-loading>
            @csrf
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Full Name *</label>
                    <input type="text" name="name" class="form-control" value="{{ old('name') }}" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Email *</label>
                    <input type="email" name="email" class="form-control" value="{{ old('email') }}" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Phone</label>
                    <input type="text" name="phone" class="form-control" value="{{ old('phone') }}">
                </div>

                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Role *</label>
                    <select name="role" class="form-select" required>
                        @foreach ($roles as $role)
                            <option value="{{ $role->name }}" @selected(old('role') === $role->name)>{{ $role->display_name ?? $role->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">User Type *</label>
                    <select name="user_type" class="form-select" required>
                        @foreach (['staff' => 'Staff / Employee', 'super_admin' => 'Super Admin', 'merchant' => 'Merchant', 'customer' => 'Customer', 'franchise' => 'Franchise Owner'] as $val => $lbl)
                            <option value="{{ $val }}" @selected(old('user_type', 'staff') === $val)>{{ $lbl }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Employee Code</label>
                    <input type="text" name="employee_code" class="form-control font-monospace" value="{{ old('employee_code') }}">
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Status *</label>
                    <select name="status" class="form-select" required>
                        <option value="active" @selected(old('status', 'active') === 'active')>Active</option>
                        <option value="inactive" @selected(old('status') === 'inactive')>Inactive</option>
                        <option value="suspended" @selected(old('status') === 'suspended')>Suspended</option>
                    </select>
                </div>

                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Company</label>
                    <select name="company_id" class="form-select">
                        @foreach ($companies as $comp)
                            <option value="{{ $comp->id }}" @selected((int) old('company_id', auth()->user()->company_id) === (int) $comp->id)>{{ $comp->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Primary Branch</label>
                    <select name="primary_branch_id" class="form-select">
                        <option value="">— None / Company-Wide —</option>
                        @foreach ($branches as $br)
                            <option value="{{ $br->id }}" @selected((int) old('primary_branch_id') === (int) $br->id)>{{ $br->name }} ({{ $br->code }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Department</label>
                    <select name="department_id" class="form-select">
                        <option value="">— Optional —</option>
                        @foreach ($departments as $dept)
                            <option value="{{ $dept->id }}" @selected((int) old('department_id') === (int) $dept->id)>{{ $dept->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-12">
                    <label class="form-label small fw-semibold">Additional Authorized Branches</label>
                    <div class="row g-2 p-2 border rounded bg-light">
                        @foreach ($branches as $br)
                            <div class="col-sm-6 col-md-4">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="branch_ids[]" value="{{ $br->id }}" id="ubr_{{ $br->id }}" @checked(in_array($br->id, old('branch_ids', [])))>
                                    <label class="form-check-label small" for="ubr_{{ $br->id }}">{{ $br->name }} ({{ $br->code }})</label>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>

                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Onboarding Mode *</label>
                    <select name="onboarding_mode" id="onboardingModeSelect" class="form-select" required>
                        <option value="invite" @selected(old('onboarding_mode', 'invite') === 'invite')>Secure Invitation Link (Recommended)</option>
                        <option value="password" @selected(old('onboarding_mode') === 'password')>Set Initial Password Now</option>
                    </select>
                </div>
                <div class="col-md-4 password-setup-field">
                    <label class="form-label small fw-semibold">Initial Password</label>
                    <input type="password" name="password" class="form-control" minlength="8">
                </div>
                <div class="col-md-4 password-setup-field">
                    <label class="form-label small fw-semibold">Confirm Password</label>
                    <input type="password" name="password_confirmation" class="form-control">
                </div>

                @can('roles.assign')
                    <div class="col-12 mt-3">
                        <label class="form-label small fw-semibold">User-Specific Permission Overrides (Optional, additive to Role)</label>
                        <div class="row g-2" style="max-height: 260px; overflow-y: auto;">
                            @foreach ($groupedPermissions as $module => $perms)
                                <div class="col-md-4">
                                    <div class="border rounded p-2 bg-light h-100">
                                        <div class="fw-bold small text-uppercase text-primary mb-1">{{ str_replace('_', ' ', $module) }}</div>
                                        @foreach ($perms as $perm)
                                            <div class="form-check form-check-inline">
                                                <input class="form-check-input" type="checkbox" name="permissions[]" value="{{ $perm->name }}" id="up_{{ $perm->id }}">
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
                <button type="submit" class="btn btn-primary">Create User</button>
                <a href="{{ route('users.index') }}" class="btn btn-outline-secondary">Cancel</a>
            </div>
        </form>
    </div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const mode = document.getElementById('onboardingModeSelect');
    const fields = document.querySelectorAll('.password-setup-field');
    const sync = () => fields.forEach(f => f.classList.toggle('d-none', mode.value === 'invite'));
    mode.addEventListener('change', sync);
    sync();
});
</script>
@endpush
