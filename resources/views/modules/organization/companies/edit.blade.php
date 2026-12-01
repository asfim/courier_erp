@extends('layouts.app')

@section('title', 'Edit Company')
@section('page_title', 'Edit Company: '.$company->name)

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('companies.index') }}">Companies</a></li>
    <li class="breadcrumb-item active">Edit</li>
@endsection

@section('content')
    <div class="erp-card p-4">
        <form action="{{ route('companies.update', $company) }}" method="POST" enctype="multipart/form-data" data-loading>
            @csrf
            @method('PUT')
            @include('modules.organization.companies._form', ['company' => $company])
            <div class="mt-4 d-flex gap-2">
                <button type="submit" class="btn btn-primary">Update Company</button>
                <a href="{{ route('companies.show', $company) }}" class="btn btn-outline-secondary">Cancel</a>
            </div>
        </form>
    </div>
@endsection
