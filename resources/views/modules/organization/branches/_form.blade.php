<div class="row g-3">
    <div class="col-md-4">
        <label class="form-label small fw-semibold">Company *</label>
        <select name="company_id" class="form-select" required>
            @foreach ($companies as $comp)
                <option value="{{ $comp->id }}" @selected((int) old('company_id', $branch->company_id ?? auth()->user()->company_id) === (int) $comp->id)>
                    {{ $comp->name }} ({{ $comp->code }})
                </option>
            @endforeach
        </select>
    </div>
    <div class="col-md-5">
        <label class="form-label small fw-semibold">Branch Name *</label>
        <input type="text" name="name" class="form-control" value="{{ old('name', $branch->name ?? '') }}" required>
    </div>
    <div class="col-md-3">
        <label class="form-label small fw-semibold">Branch Code *</label>
        <input type="text" name="code" class="form-control font-monospace" value="{{ old('code', $branch->code ?? '') }}" required>
    </div>
    <div class="col-md-3">
        <label class="form-label small fw-semibold">Branch Type *</label>
        <select name="branch_type" class="form-select" required>
            @foreach (\App\Modules\Organization\Models\Branch::TYPES as $key => $label)
                <option value="{{ $key }}" @selected(old('branch_type', $branch->branch_type ?? 'main') === $key)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-md-3">
        <label class="form-label small fw-semibold">Operating Status *</label>
        <select name="operating_status" class="form-select" required>
            @foreach (\App\Modules\Organization\Models\Branch::OPERATING_STATUSES as $key => $label)
                <option value="{{ $key }}" @selected(old('operating_status', $branch->operating_status ?? 'active') === $key)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-md-3">
        <label class="form-label small fw-semibold">Branch Manager</label>
        <select name="manager_id" class="form-select">
            <option value="">— Unassigned —</option>
            @foreach ($managers as $mgr)
                <option value="{{ $mgr->id }}" @selected((int) old('manager_id', $branch->manager_id ?? 0) === (int) $mgr->id)>{{ $mgr->name }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-md-3">
        <label class="form-label small fw-semibold">Opening Date</label>
        <input type="date" name="opening_date" class="form-control" value="{{ old('opening_date', isset($branch) && $branch->opening_date ? $branch->opening_date->format('Y-m-d') : '') }}">
    </div>
    <div class="col-md-4">
        <label class="form-label small fw-semibold">Phone</label>
        <input type="text" name="phone" class="form-control" value="{{ old('phone', $branch->phone ?? '') }}">
    </div>
    <div class="col-md-4">
        <label class="form-label small fw-semibold">Alternative Phone</label>
        <input type="text" name="alternative_phone" class="form-control" value="{{ old('alternative_phone', $branch->alternative_phone ?? '') }}">
    </div>
    <div class="col-md-4">
        <label class="form-label small fw-semibold">Email</label>
        <input type="email" name="email" class="form-control" value="{{ old('email', $branch->email ?? '') }}">
    </div>
    <div class="col-md-3">
        <label class="form-label small fw-semibold">Division</label>
        <input type="text" name="division" class="form-control" value="{{ old('division', $branch->division ?? '') }}">
    </div>
    <div class="col-md-3">
        <label class="form-label small fw-semibold">District</label>
        <input type="text" name="district" class="form-control" value="{{ old('district', $branch->district ?? '') }}">
    </div>
    <div class="col-md-3">
        <label class="form-label small fw-semibold">Upazila / Thana</label>
        <input type="text" name="upazila" class="form-control" value="{{ old('upazila', $branch->upazila ?? '') }}">
    </div>
    <div class="col-md-3">
        <label class="form-label small fw-semibold">Area</label>
        <input type="text" name="area" class="form-control" value="{{ old('area', $branch->area ?? '') }}">
    </div>
    <div class="col-md-3">
        <label class="form-label small fw-semibold">Latitude</label>
        <input type="number" step="0.0000001" name="latitude" class="form-control" value="{{ old('latitude', $branch->latitude ?? '') }}">
    </div>
    <div class="col-md-3">
        <label class="form-label small fw-semibold">Longitude</label>
        <input type="number" step="0.0000001" name="longitude" class="form-control" value="{{ old('longitude', $branch->longitude ?? '') }}">
    </div>
    <div class="col-md-6 d-flex align-items-end">
        <div class="form-check mb-2">
            <input type="checkbox" name="is_head_office" id="is_head_office" value="1" class="form-check-input" @checked(old('is_head_office', $branch->is_head_office ?? false))>
            <label for="is_head_office" class="form-check-label small fw-semibold">Designate as Head Office</label>
        </div>
    </div>
    <div class="col-12">
        <label class="form-label small fw-semibold">Full Address</label>
        <textarea name="address" rows="2" class="form-control">{{ old('address', $branch->address ?? '') }}</textarea>
    </div>
</div>
