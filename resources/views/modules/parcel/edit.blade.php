@extends('layouts.app')

@section('title', 'Edit Parcel '.$parcel->tracking_number)
@section('page_title', 'Edit Booking: '.$parcel->tracking_number)
@section('page_subtitle', 'Edit origin, merchant, destination, parcel details, and booking charges while parcel is in editable state.')

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('parcels.index') }}">Parcels</a></li>
    <li class="breadcrumb-item"><a href="{{ route('parcels.show', $parcel) }}">{{ $parcel->tracking_number }}</a></li>
    <li class="breadcrumb-item active">Edit</li>
@endsection

@section('content')
    <form action="{{ route('parcels.update', $parcel) }}" method="POST" enctype="multipart/form-data" id="parcelBookingForm" data-loading>
        @csrf
        @method('PUT')

        @include('modules.parcel._form')
    </form>

    @include('modules.parcel._quick_modals')
@endsection

@push('scripts')
    @include('modules.parcel._form_scripts')
@endpush
