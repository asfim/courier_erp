@extends('layouts.app')

@section('title', 'System Settings')
@section('page_title', 'System Settings')
@section('page_subtitle', 'Configure general locale, currency, parcel tracking format, and security policies.')

@section('breadcrumbs')
    <li class="breadcrumb-item active">System Settings</li>
@endsection

@section('content')
    <div class="erp-card p-4">
        <form action="{{ route('settings.update') }}" method="POST" data-loading>
            @csrf
            @method('PUT')
            <h6 class="fw-bold text-primary mb-3"><i class="bi bi-gear me-1"></i>General &amp; Regional Settings</h6>
            <div class="row g-3 mb-4">
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">ERP Application Title *</label>
                    <input type="text" name="app_title" class="form-control" value="{{ old('app_title', $values['app_title']) }}" required>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold">Currency *</label>
                    <input type="text" name="currency" class="form-control" value="{{ old('currency', $values['currency']) }}" required>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold">Symbol *</label>
                    <input type="text" name="currency_symbol" class="form-control" value="{{ old('currency_symbol', $values['currency_symbol']) }}" required>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold">Timezone *</label>
                    <input type="text" name="timezone" class="form-control" value="{{ old('timezone', $values['timezone']) }}" required>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold">Date Format *</label>
                    <input type="text" name="date_format" class="form-control" value="{{ old('date_format', $values['date_format']) }}" required>
                </div>
            </div>

            <h6 class="fw-bold text-primary mb-3"><i class="bi bi-box me-1"></i>Parcel Defaults</h6>
            <div class="row g-3 mb-4">
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Tracking Number Prefix *</label>
                    <input type="text" name="tracking_prefix" class="form-control font-monospace" value="{{ old('tracking_prefix', $values['tracking_prefix']) }}" required>
                    <div class="form-text">Example format: {{ $values['tracking_prefix'] }}-20261201-000001</div>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Default Weight (KG) *</label>
                    <input type="number" step="0.001" name="default_weight_kg" class="form-control" value="{{ old('default_weight_kg', $values['default_weight_kg']) }}" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Maximum Parcel Weight (KG) *</label>
                    <input type="number" step="0.001" name="max_weight_kg" class="form-control" value="{{ old('max_weight_kg', $values['max_weight_kg']) }}" required>
                </div>
            </div>

            <h6 class="fw-bold text-primary mb-3"><i class="bi bi-shield-lock me-1"></i>Security &amp; Lockout Policy</h6>
            <div class="row g-3 mb-4">
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Max Failed Login Attempts *</label>
                    <input type="number" name="max_failed_login_attempts" class="form-control" value="{{ old('max_failed_login_attempts', $values['max_failed_login_attempts']) }}" min="3" max="20" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Lockout Duration (Minutes) *</label>
                    <input type="number" name="lockout_minutes" class="form-control" value="{{ old('lockout_minutes', $values['lockout_minutes']) }}" min="5" max="1440" required>
                </div>
                <div class="col-md-4 d-flex align-items-end">
                    <div class="form-check mb-2">
                        <input class="form-check-input" type="checkbox" name="enforce_2fa_for_admins" id="enforce2fa" value="1" @checked(old('enforce_2fa_for_admins', $values['enforce_2fa_for_admins']))>
                        <label class="form-check-label small fw-semibold" for="enforce2fa">Recommend/Flag 2FA for Admin Roles</label>
                    </div>
                </div>
            </div>

            @can('settings.manage_settings')
                <button type="submit" class="btn btn-primary px-4">Save Settings</button>
            @endcan
        </form>
    </div>
@endsection
