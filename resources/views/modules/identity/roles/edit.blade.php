@extends('layouts.app')

@section('title', 'Edit Role Permissions')
@section('page_title', 'Configure Role: '.($role->display_name ?? $role->name))

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('roles.index') }}">Roles</a></li>
    <li class="breadcrumb-item active">{{ $role->name }}</li>
@endsection

@section('content')
    <div class="erp-card p-4">
        <form action="{{ route('roles.update', $role) }}" method="POST" data-loading>
            @csrf @method('PUT')
            <div class="row g-3 mb-4">
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Display Name *</label>
                    <input type="text" name="display_name" class="form-control" value="{{ old('display_name', $role->display_name ?? $role->name) }}" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Data Scope Level *</label>
                    <select name="scope_level" class="form-select" required>
                        @foreach (['all', 'company', 'branch', 'hub', 'pickup_agent', 'delivery_man', 'merchant', 'customer', 'franchise'] as $sc)
                            <option value="{{ $sc }}" @selected(old('scope_level', $role->scope_level) === $sc)>{{ ucwords(str_replace('_', ' ', $sc)) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Description</label>
                    <input type="text" name="description" class="form-control" value="{{ old('description', $role->description) }}">
                </div>
            </div>

            <div class="d-flex justify-content-between align-items-center mb-3">
                <h6 class="fw-bold mb-0">Module Permission Matrix</h6>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-sm btn-outline-secondary" onclick="document.querySelectorAll('.perm-box').forEach(c => c.checked = true)">Select All</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary" onclick="document.querySelectorAll('.perm-box').forEach(c => c.checked = false)">Clear All</button>
                </div>
            </div>

            <div class="row g-3">
                @foreach ($groupedPermissions as $module => $perms)
                    <div class="col-md-4">
                        <div class="border rounded p-3 bg-light h-100">
                            <div class="fw-bold small text-uppercase text-primary mb-2">{{ str_replace('_', ' ', $module) }}</div>
                            @foreach ($perms as $perm)
                                <div class="form-check">
                                    <input class="form-check-input perm-box" type="checkbox" name="permissions[]" value="{{ $perm->name }}" id="perm_{{ $perm->id }}" @checked(in_array($perm->name, old('permissions', $assigned)))>
                                    <label class="form-check-label small" for="perm_{{ $perm->id }}">{{ $perm->display_name }}</label>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="mt-4 d-flex gap-2">
                <button type="submit" class="btn btn-primary">Save Role Permissions</button>
                <a href="{{ route('roles.index') }}" class="btn btn-outline-secondary">Back</a>
            </div>
        </form>
    </div>
@endsection
