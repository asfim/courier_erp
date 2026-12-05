@extends('layouts.app')

@section('title', 'Book New Parcel')
@section('page_title', $duplicate ? 'Duplicate Parcel Booking (From '.$duplicate->tracking_number.')' : 'Single Parcel Booking')
@section('page_subtitle', 'Creates an immutable tracking number and captures a booking-time pricing snapshot.')

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('parcels.index') }}">Parcels</a></li>
    <li class="breadcrumb-item active">Book</li>
@endsection

@section('content')
    <form action="{{ route('parcels.store') }}" method="POST" enctype="multipart/form-data" id="parcelBookingForm" data-loading>
        @csrf
        <input type="hidden" name="idempotency_key" value="{{ $idempotencyKey }}">

        @include('modules.parcel._form')
    </form>

    @include('modules.parcel._quick_modals')
@endsection

@push('scripts')
    @include('modules.parcel._form_scripts')
@endpush
