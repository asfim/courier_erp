@extends('layouts.app')

@section('title', 'Edit Hub')
@section('page_title', 'Edit Hub: '.$hub->name)

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('hubs.index') }}">Hubs</a></li>
    <li class="breadcrumb-item active">Edit</li>
@endsection

@section('content')
    <div class="erp-card p-4">
        <form action="{{ route('hubs.update', $hub) }}" method="POST" data-loading>
            @csrf @method('PUT')
            <div class="row g-3">
                <div class="col-md-6"><label class="form-label small fw-semibold">Hub Name *</label><input type="text" name="name" class="form-control" value="{{ old('name', $hub->name) }}" required></div>
                <div class="col-md-3"><label class="form-label small fw-semibold">Hub Code *</label><input type="text" name="code" class="form-control font-monospace" value="{{ old('code', $hub->code) }}" required></div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Hub Type *</label>
                    <select name="hub_type" class="form-select" required>
                        @foreach (\App\Modules\Hub\Models\Hub::TYPES as $k => $lbl)
                            <option value="{{ $k }}" @selected($hub->hub_type === $k)>{{ $lbl }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Linked Branch</label>
                    <select name="branch_id" class="form-select">
                        <option value="">Independent</option>
                        @foreach ($branches as $br)
                            <option value="{{ $br->id }}" @selected((int) $hub->branch_id === (int) $br->id)>{{ $br->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Hub Manager</label>
                    <select name="manager_id" class="form-select">
                        <option value="">Unassigned</option>
                        @foreach ($managers as $m)
                            <option value="{{ $m->id }}" @selected((int) $hub->manager_id === (int) $m->id)>{{ $m->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Status *</label>
                    <select name="status" class="form-select" required>
                        <option value="active" @selected($hub->status === 'active')>Active</option>
                        <option value="inactive" @selected($hub->status === 'inactive')>Inactive</option>
                    </select>
                </div>
                <div class="col-md-4"><label class="form-label small fw-semibold">Phone</label><input type="text" name="phone" class="form-control" value="{{ old('phone', $hub->phone) }}"></div>
                <div class="col-md-4"><label class="form-label small fw-semibold">Division</label><input type="text" name="division" class="form-control" value="{{ old('division', $hub->division) }}"></div>
                <div class="col-md-4"><label class="form-label small fw-semibold">District</label><input type="text" name="district" class="form-control" value="{{ old('district', $hub->district) }}"></div>
                <div class="col-12"><label class="form-label small fw-semibold">Address</label><textarea name="address" rows="2" class="form-control">{{ old('address', $hub->address) }}</textarea></div>
            </div>
            <div class="mt-4 d-flex gap-2">
                <button type="submit" class="btn btn-primary">Save Hub</button>
                <a href="{{ route('hubs.show', $hub) }}" class="btn btn-outline-secondary">Cancel</a>
            </div>
        </form>
    </div>
@endsection
