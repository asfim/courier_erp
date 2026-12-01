@extends('layouts.app')

@section('title', 'Create Company')
@section('page_title', 'Create Company')

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('companies.index') }}">Companies</a></li>
    <li class="breadcrumb-item active">Create</li>
@endsection

@section('content')
    <div class="erp-card p-4">
        <form action="{{ route('companies.store') }}" method="POST" enctype="multipart/form-data" data-loading>
            @csrf
            @include('modules.organization.companies._form')
            <div class="mt-4 d-flex gap-2">
                <button type="submit" class="btn btn-primary">Save Company</button>
                <a href="{{ route('companies.index') }}" class="btn btn-outline-secondary">Cancel</a>
            </div>
        </form>
    </div>
@endsection
