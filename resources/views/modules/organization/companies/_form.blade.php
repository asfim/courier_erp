<div class="row g-3">
    <div class="col-md-8">
        <label class="form-label small fw-semibold">Company Name *</label>
        <input type="text" name="name" class="form-control" value="{{ old('name', $company->name ?? '') }}" required>
    </div>
    <div class="col-md-4">
        <label class="form-label small fw-semibold">Company Code *</label>
        <input type="text" name="code" class="form-control font-monospace" value="{{ old('code', $company->code ?? '') }}" required>
    </div>
    <div class="col-md-4">
        <label class="form-label small fw-semibold">Phone</label>
        <input type="text" name="phone" class="form-control" value="{{ old('phone', $company->phone ?? '') }}">
    </div>
    <div class="col-md-4">
        <label class="form-label small fw-semibold">Email</label>
        <input type="email" name="email" class="form-control" value="{{ old('email', $company->email ?? '') }}">
    </div>
    <div class="col-md-4">
        <label class="form-label small fw-semibold">Website</label>
        <input type="url" name="website" class="form-control" value="{{ old('website', $company->website ?? '') }}">
    </div>
    <div class="col-md-4">
        <label class="form-label small fw-semibold">Registration Number</label>
        <input type="text" name="registration_number" class="form-control" value="{{ old('registration_number', $company->registration_number ?? '') }}">
    </div>
    <div class="col-md-4">
        <label class="form-label small fw-semibold">Tax / BIN Number</label>
        <input type="text" name="tax_number" class="form-control" value="{{ old('tax_number', $company->tax_number ?? '') }}">
    </div>
    <div class="col-md-2">
        <label class="form-label small fw-semibold">Currency *</label>
        <input type="text" name="currency" class="form-control" value="{{ old('currency', $company->currency ?? 'BDT') }}" required>
    </div>
    <div class="col-md-2">
        <label class="form-label small fw-semibold">Status *</label>
        <select name="status" class="form-select" required>
            <option value="active" @selected(old('status', $company->status ?? 'active') === 'active')>Active</option>
            <option value="inactive" @selected(old('status', $company->status ?? '') === 'inactive')>Inactive</option>
        </select>
    </div>
    <div class="col-md-6">
        <label class="form-label small fw-semibold">Timezone *</label>
        <input type="text" name="timezone" class="form-control" value="{{ old('timezone', $company->timezone ?? 'Asia/Dhaka') }}" required>
    </div>
    <div class="col-md-6">
        <label class="form-label small fw-semibold">Company Logo (Optional)</label>
        <input type="file" name="logo" class="form-control" accept="image/*">
    </div>
    <div class="col-12">
        <label class="form-label small fw-semibold">Headquarters Address</label>
        <textarea name="address" rows="2" class="form-control">{{ old('address', $company->address ?? '') }}</textarea>
    </div>
</div>
