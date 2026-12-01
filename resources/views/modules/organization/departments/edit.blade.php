@extends('layouts.app')

@section('title', 'Edit Department')
@section('page_title', 'Edit Department: '.$department->name)

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('departments.index') }}">Departments</a></li>
    <li class="breadcrumb-item active">Edit</li>
@endsection

@section('content')
    <div class="erp-card p-4">
        <form action="{{ route('departments.update', $department) }}" method="POST" data-loading>
            @csrf @method('PUT')
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Company *</label>
                    <select name="company_id" class="form-select" required>
                        @foreach ($companies as $comp)
                            <option value="{{ $comp->id }}" @selected((int) $department->company_id === (int) $comp->id)>{{ $comp->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Branch (Optional)</label>
                    <select name="branch_id" class="form-select">
                        <option value="">Company-Wide</option>
                        @foreach ($branches as $br)
                            <option value="{{ $br->id }}" @selected((int) $department->branch_id === (int) $br->id)>{{ $br->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Status *</label>
                    <select name="status" class="form-select" required>
                        <option value="active" @selected($department->status === 'active')>Active</option>
                        <option value="inactive" @selected($department->status === 'inactive')>Inactive</option>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-semibold">Department Name *</label>
                    <input type="text" name="name" class="form-control" value="{{ old('name', $department->name) }}" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-semibold">Code *</label>
                    <input type="text" name="code" class="form-control font-monospace" value="{{ old('code', $department->code) }}" required>
                </div>
                <div class="col-12">
                    <label class="form-label small fw-semibold">Description</label>
                    <input type="text" name="description" class="form-control" value="{{ old('description', $department->description) }}">
                </div>
            </div>
            <div class="mt-4 d-flex gap-2">
                <button type="submit" class="btn btn-primary">Update Department</button>
                <a href="{{ route('departments.index') }}" class="btn btn-outline-secondary">Cancel</a>
            </div>
        </form>
    </div>
@endsection
