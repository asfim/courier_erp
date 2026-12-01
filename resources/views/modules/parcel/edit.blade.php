@extends('layouts.app')

@section('title', 'Edit Parcel '.$parcel->tracking_number)
@section('page_title', 'Edit Booking: '.$parcel->tracking_number)

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('parcels.index') }}">Parcels</a></li>
    <li class="breadcrumb-item"><a href="{{ route('parcels.show', $parcel) }}">{{ $parcel->tracking_number }}</a></li>
    <li class="breadcrumb-item active">Edit</li>
@endsection

@section('content')
    <div class="erp-card p-4">
        <form action="{{ route('parcels.update', $parcel) }}" method="POST" data-loading>
            @csrf @method('PUT')
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Destination Branch</label>
                    <select name="destination_branch_id" class="form-select">
                        @foreach ($destinationBranches as $br)
                            <option value="{{ $br->id }}" @selected((int) $parcel->destination_branch_id === (int) $br->id)>{{ $br->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Invoice Number</label>
                    <input type="text" name="invoice_number" class="form-control" value="{{ old('invoice_number', $parcel->invoice_number) }}">
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Booking Type</label>
                    <select name="booking_type" class="form-select">
                        @foreach (\App\Modules\Parcel\Models\Parcel::BOOKING_TYPES as $k => $lbl)
                            <option value="{{ $k }}" @selected($parcel->booking_type === $k)>{{ $lbl }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Sender Name *</label>
                    <input type="text" name="sender_name" class="form-control" value="{{ old('sender_name', $parcel->sender_name) }}" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Sender Phone *</label>
                    <input type="text" name="sender_phone" class="form-control" value="{{ old('sender_phone', $parcel->sender_phone) }}" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Category *</label>
                    <select name="parcel_category" class="form-select">
                        @foreach (\App\Modules\Parcel\Models\Parcel::CATEGORIES as $k => $lbl)
                            <option value="{{ $k }}" @selected($parcel->parcel_category === $k)>{{ $lbl }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12">
                    <label class="form-label small fw-semibold">Sender Address *</label>
                    <textarea name="sender_address" rows="2" class="form-control" required>{{ old('sender_address', $parcel->sender_address) }}</textarea>
                </div>

                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Receiver Name *</label>
                    <input type="text" name="receiver_name" class="form-control" value="{{ old('receiver_name', $parcel->receiver_name) }}" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Receiver Phone *</label>
                    <input type="text" name="receiver_phone" class="form-control" value="{{ old('receiver_phone', $parcel->receiver_phone) }}" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Payment Type *</label>
                    <select name="payment_type" class="form-select">
                        @foreach (\App\Modules\Parcel\Models\Parcel::PAYMENT_TYPES as $k => $lbl)
                            <option value="{{ $k }}" @selected($parcel->payment_type === $k)>{{ $lbl }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12">
                    <label class="form-label small fw-semibold">Receiver Address *</label>
                    <textarea name="receiver_address" rows="2" class="form-control" required>{{ old('receiver_address', $parcel->receiver_address) }}</textarea>
                </div>

                <div class="col-md-6">
                    <label class="form-label small fw-semibold">Product Description *</label>
                    <input type="text" name="product_description" class="form-control" value="{{ old('product_description', $parcel->product_description) }}" required>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold">Quantity *</label>
                    <input type="number" name="quantity" class="form-control" value="{{ old('quantity', $parcel->quantity) }}" required>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold">Weight (KG) *</label>
                    <input type="number" step="0.1" name="weight_kg" class="form-control" value="{{ old('weight_kg', $parcel->weight_kg) }}" required>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold">COD Amount</label>
                    <input type="number" step="0.01" name="cod_amount" class="form-control" value="{{ old('cod_amount', $parcel->cod_amount) }}">
                </div>
            </div>
            <div class="mt-4 d-flex gap-2">
                <button type="submit" class="btn btn-primary">Update &amp; Recalculate Snapshot</button>
                <a href="{{ route('parcels.show', $parcel) }}" class="btn btn-outline-secondary">Cancel</a>
            </div>
        </form>
    </div>
@endsection
