@extends('layouts.app')

@section('title', 'Open Support Ticket')
@section('page_title', 'Open Support Ticket')
@section('page_subtitle', 'Submit a support ticket with automatic priority SLA tracking.')

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('support.index') }}">Support Helpdesk</a></li>
    <li class="breadcrumb-item active">New Ticket</li>
@endsection

@section('content')
    <div class="erp-card p-4" style="max-width: 780px;">
        <form method="POST" action="{{ route('support.store') }}" class="row g-3">
            @csrf
            <div class="col-md-6">
                <label class="form-label small fw-semibold mb-1">Category *</label>
                <select name="category" class="form-select form-select-sm" required>
                    @foreach (\App\Modules\Support\Models\SupportTicket::CATEGORIES as $k => $lbl)
                        <option value="{{ $k }}" @selected(old('category') === $k)>{{ $lbl }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-6">
                <label class="form-label small fw-semibold mb-1">Priority / SLA *</label>
                <select name="priority" class="form-select form-select-sm" required>
                    @foreach (\App\Modules\Support\Models\SupportTicket::PRIORITIES as $k => $lbl)
                        <option value="{{ $k }}" @selected(old('priority', 'medium') === $k)>{{ $lbl }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-12">
                <label class="form-label small fw-semibold mb-1">Related Parcel (Optional)</label>
                <select name="parcel_id" class="form-select form-select-sm">
                    <option value="">Not parcel specific</option>
                    @foreach ($parcels as $p)
                        <option value="{{ $p->id }}" @selected((int) old('parcel_id') === (int) $p->id)>
                            {{ $p->tracking_number }} ({{ ucwords(str_replace('_', ' ', $p->current_status)) }})
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-12">
                <label class="form-label small fw-semibold mb-1">Subject *</label>
                <input type="text" name="subject" class="form-control form-control-sm" value="{{ old('subject') }}" maxlength="200" required>
            </div>
            <div class="col-12">
                <label class="form-label small fw-semibold mb-1">Description *</label>
                <textarea name="description" rows="4" class="form-control form-control-sm" maxlength="3000" required>{{ old('description') }}</textarea>
            </div>
            <div class="col-12 d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-primary">Submit Ticket</button>
                <a href="{{ route('support.index') }}" class="btn btn-sm btn-outline-secondary">Cancel</a>
            </div>
        </form>
    </div>
@endsection
