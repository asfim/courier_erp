@extends('layouts.app')

@section('title', 'Create Custom Role')
@section('page_title', 'Create Custom Role')

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('roles.index') }}">Roles</a></li>
    <li class="breadcrumb-item active">Create</li>
@endsection

@section('content')
    <div class="erp-card p-4">
        <form action="{{ route('roles.store') }}" method="POST" data-loading>
            @csrf
            <div class="row g-3 mb-4">
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Role System Name *</label>
                    <input type="text" name="name" class="form-control" value="{{ old('name') }}" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Display Name *</label>
                    <input type="text" name="display_name" class="form-control" value="{{ old('display_name') }}" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Data Scope Level *</label>
                    <select name="scope_level" class="form-select" required>
                        @foreach (['company', 'branch', 'hub', 'pickup_agent', 'delivery_man', 'merchant', 'customer', 'franchise', 'all'] as $sc)
                            <option value="{{ $sc }}" @selected(old('scope_level', 'branch') === $sc)>{{ ucwords(str_replace('_', ' ', $sc)) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12">
                    <label class="form-label small fw-semibold">Description</label>
                    <input type="text" name="description" class="form-control" value="{{ old('description') }}">
                </div>
            </div>

            <h6 class="fw-bold mb-3">Module Permission Matrix</h6>
            <div class="row g-3">
                @foreach ($groupedPermissions as $module => $perms)
                    <div class="col-md-4">
                        <div class="border rounded p-3 bg-light h-100">
                            <div class="fw-bold small text-uppercase text-primary mb-2">{{ str_replace('_', ' ', $module) }}</div>
                            @foreach ($perms as $perm)
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="permissions[]" value="{{ $perm->name }}" id="perm_{{ $perm->id }}">
                                    <label class="form-check-label small" for="perm_{{ $perm->id }}">{{ $perm->display_name }}</label>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="mt-4 d-flex gap-2">
                <button type="submit" class="btn btn-primary">Create Role</button>
                <a href="{{ route('roles.index') }}" class="btn btn-outline-secondary">Cancel</a>
            </div>
        </form>
    </div>
@endsection
