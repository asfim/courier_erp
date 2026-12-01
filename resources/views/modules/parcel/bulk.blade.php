@extends('layouts.app')

@section('title', 'Bulk Parcel Booking')
@section('page_title', 'Bulk Parcel Booking')
@section('page_subtitle', 'Create multiple parcel shipments simultaneously inside one atomic batch.')

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('parcels.index') }}">Parcels</a></li>
    <li class="breadcrumb-item active">Bulk Booking</li>
@endsection

@section('content')
    <div class="erp-card p-4">
        <form action="{{ route('parcels.bulk.store') }}" method="POST" data-loading>
            @csrf
            <div class="row g-3 mb-4">
                @if ($activeMerchant)
                    <input type="hidden" name="company_id" value="{{ $activeMerchant->company_id }}">
                    <input type="hidden" name="merchant_id" value="{{ $activeMerchant->id }}">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Merchant</label>
                        <input type="text" class="form-control" value="{{ $activeMerchant->business_name }}" disabled>
                    </div>
                @else
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Company *</label>
                        <select name="company_id" class="form-select" required>
                            @foreach ($companies as $comp)
                                <option value="{{ $comp->id }}" @selected((int) auth()->user()->company_id === (int) $comp->id)>{{ $comp->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Origin Branch *</label>
                        <select name="origin_branch_id" class="form-select" required>
                            @foreach ($originBranches as $br)
                                <option value="{{ $br->id }}">{{ $br->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Merchant (Optional)</label>
                        <select name="merchant_id" class="form-select">
                            <option value="">Walk-In / Direct</option>
                            @foreach ($merchants as $m)
                                <option value="{{ $m->id }}">{{ $m->business_name }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif
            </div>

            <div class="table-responsive mb-3">
                <table class="table table-bordered table-sm align-middle" id="bulkRowsTable">
                    <thead>
                    <tr>
                        <th>Receiver Name *</th>
                        <th>Receiver Phone *</th>
                        <th>Delivery Address *</th>
                        <th>Dest. Branch</th>
                        <th>Item Description *</th>
                        <th style="width: 90px;">Weight</th>
                        <th style="width: 110px;">COD</th>
                        <th>Type</th>
                        <th>Pay</th>
                        <th></th>
                    </tr>
                    </thead>
                    <tbody id="bulkRowsBody">
                    <tr>
                        <td><input type="text" name="rows[0][receiver_name]" class="form-control form-control-sm" required></td>
                        <td><input type="text" name="rows[0][receiver_phone]" class="form-control form-control-sm" required></td>
                        <td><input type="text" name="rows[0][receiver_address]" class="form-control form-control-sm" required></td>
                        <td>
                            <select name="rows[0][destination_branch_id]" class="form-select form-select-sm">
                                <option value="">Same</option>
                                @foreach ($destinationBranches as $br)
                                    <option value="{{ $br->id }}">{{ $br->code }}</option>
                                @endforeach
                            </select>
                        </td>
                        <td><input type="text" name="rows[0][product_description]" class="form-control form-control-sm" required></td>
                        <td><input type="number" step="0.1" min="0.1" name="rows[0][weight_kg]" class="form-control form-control-sm" value="1.0" required></td>
                        <td><input type="number" step="0.01" min="0" name="rows[0][cod_amount]" class="form-control form-control-sm" value="0"></td>
                        <td>
                            <select name="rows[0][booking_type]" class="form-select form-select-sm">
                                <option value="regular">Regular</option>
                                <option value="express">Express</option>
                                <option value="same_day">Same Day</option>
                            </select>
                        </td>
                        <td>
                            <select name="rows[0][payment_type]" class="form-select form-select-sm">
                                <option value="cod">COD</option>
                                <option value="prepaid">Prepaid</option>
                            </select>
                        </td>
                        <td><button type="button" class="btn btn-sm btn-outline-danger remove-row" disabled>&times;</button></td>
                    </tr>
                    </tbody>
                </table>
            </div>

            <div class="d-flex justify-content-between">
                <button type="button" class="btn btn-sm btn-outline-primary" id="addBulkRow"><i class="bi bi-plus-lg me-1"></i>Add Parcel Row</button>
                <div class="d-flex gap-2">
                    <a href="{{ route('parcels.index') }}" class="btn btn-sm btn-outline-secondary">Cancel</a>
                    <button type="submit" class="btn btn-sm btn-primary px-4">Create Bulk Bookings</button>
                </div>
            </div>
        </form>
    </div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const tbody = document.getElementById('bulkRowsBody');
    let idx = 1;
    document.getElementById('addBulkRow').addEventListener('click', () => {
        const clone = tbody.rows[0].cloneNode(true);
        clone.querySelectorAll('input, select').forEach((el) => {
            el.name = el.name.replace(/rows\[\d+\]/, `rows[${idx}]`);
            if (el.tagName === 'INPUT') el.value = el.name.includes('weight_kg') ? '1.0' : (el.name.includes('cod_amount') ? '0' : '');
        });
        clone.querySelector('.remove-row').disabled = false;
        tbody.appendChild(clone);
        idx++;
    });

    tbody.addEventListener('click', (e) => {
        if (e.target.classList.contains('remove-row') && tbody.rows.length > 1) {
            e.target.closest('tr').remove();
        }
    });
});
</script>
@endpush
