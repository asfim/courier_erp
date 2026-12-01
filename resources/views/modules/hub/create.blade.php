@extends('layouts.app')

@section('title', 'Create Hub')
@section('page_title', 'Create Logistics Hub')

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('hubs.index') }}">Hubs</a></li>
    <li class="breadcrumb-item active">Create</li>
@endsection

@section('content')
    <div class="erp-card p-4">
        <form action="{{ route('hubs.store') }}" method="POST" data-loading>
            @csrf
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Company *</label>
                    <select name="company_id" class="form-select" required>
                        @foreach ($companies as $comp)
                            <option value="{{ $comp->id }}">{{ $comp->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Hub Name *</label>
                    <input type="text" name="name" class="form-control" value="{{ old('name') }}" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Hub Code *</label>
                    <input type="text" name="code" class="form-control font-monospace" value="{{ old('code') }}" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Hub Type *</label>
                    <select name="hub_type" class="form-select" required>
                        @foreach (\App\Modules\Hub\Models\Hub::TYPES as $k => $lbl)
                            <option value="{{ $k }}">{{ $lbl }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Linked Branch</label>
                    <select name="branch_id" class="form-select">
                        <option value="">Independent</option>
                        @foreach ($branches as $br)
                            <option value="{{ $br->id }}">{{ $br->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Hub Manager</label>
                    <select name="manager_id" class="form-select">
                        <option value="">Unassigned</option>
                        @foreach ($managers as $m)
                            <option value="{{ $m->id }}">{{ $m->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Status *</label>
                    <select name="status" class="form-select" required>
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                    </select>
                </div>
                <div class="col-md-4"><label class="form-label small fw-semibold">Phone</label><input type="text" name="phone" class="form-control"></div>
                <div class="col-md-4"><label class="form-label small fw-semibold">Division</label><input type="text" name="division" class="form-control"></div>
                <div class="col-md-4"><label class="form-label small fw-semibold">District</label><input type="text" name="district" class="form-control"></div>
                <div class="col-12"><label class="form-label small fw-semibold">Address</label><textarea name="address" rows="2" class="form-control"></textarea></div>
            </div>
            <div class="mt-4 d-flex gap-2">
                <button type="submit" class="btn btn-primary">Create Hub</button>
                <a href="{{ route('hubs.index') }}" class="btn btn-outline-secondary">Cancel</a>
            </div>
        </form>
    </div>
@endsection
