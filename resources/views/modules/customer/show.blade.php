@extends('layouts.app')

@section('title', $customer->name)
@section('page_title', $customer->name)
@section('page_subtitle', $customer->customer_code.' • '.$customer->phone)

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('customers.index') }}">Customers</a></li>
    <li class="breadcrumb-item active">{{ $customer->customer_code }}</li>
@endsection

@section('page_actions')
    @can('update', $customer)
        <a href="{{ route('customers.edit', $customer) }}" class="btn btn-sm btn-primary">Edit Customer</a>
    @endcan
@endsection

@section('content')
    <div class="row g-4">
        <div class="col-lg-5">
            <div class="erp-card p-4">
                <h6 class="fw-bold mb-3">Address Book ({{ $customer->addresses->count() }})</h6>
                @foreach ($customer->addresses as $addr)
                    <div class="border rounded p-2 mb-2 small">
                        <div class="fw-semibold">{{ $addr->label }} @if($addr->is_default)<span class="badge text-bg-primary">Default</span>@endif</div>
                        <div>{{ $addr->recipient_name }} &bull; {{ $addr->phone }}</div>
                        <div class="text-muted">{{ $addr->address }}</div>
                    </div>
                @endforeach

                @can('update', $customer)
                    <hr>
                    <form action="{{ route('customers.addresses.store', $customer) }}" method="POST" class="row g-2">
                        @csrf
                        <div class="col-6"><input type="text" name="label" class="form-control form-control-sm" placeholder="Label (Home/Office)" required></div>
                        <div class="col-6"><input type="text" name="recipient_name" class="form-control form-control-sm" value="{{ $customer->name }}" required></div>
                        <div class="col-6"><input type="text" name="phone" class="form-control form-control-sm" value="{{ $customer->phone }}" required></div>
                        <div class="col-6"><input type="text" name="landmark" class="form-control form-control-sm" placeholder="Landmark"></div>
                        <div class="col-12"><input type="text" name="address" class="form-control form-control-sm" placeholder="Full Delivery Address" required></div>
                        <div class="col-12"><button type="submit" class="btn btn-sm btn-outline-primary">Save Address</button></div>
                    </form>
                @endcan
            </div>
        </div>

        <div class="col-lg-7">
            <div class="erp-card overflow-hidden">
                <div class="p-3 border-bottom"><h6 class="fw-bold mb-0">Parcel &amp; Delivery History</h6></div>
                <div class="table-responsive">
                    <table class="table table-hover table-sm mb-0">
                        <thead><tr><th>Tracking #</th><th>Product</th><th>COD</th><th>Status</th><th>Date</th></tr></thead>
                        <tbody>
                        @forelse ($parcels as $parcel)
                            <tr>
                                <td><a href="{{ route('parcels.show', $parcel) }}" class="fw-semibold font-monospace text-decoration-none">{{ $parcel->tracking_number }}</a></td>
                                <td class="small">{{ $parcel->product_description }}</td>
                                <td class="small">{{ config('erp.currency_symbol') }} {{ number_format((float) $parcel->cod_amount, 2) }}</td>
                                <td><span class="badge text-bg-light border text-dark">{{ $parcel->current_status }}</span></td>
                                <td class="small text-muted">{{ $parcel->created_at?->format('d M Y') }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center text-muted py-3">No parcels recorded for this customer yet.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="p-3 border-top">{{ $parcels->links() }}</div>
            </div>
        </div>
    </div>
@endsection
