@extends('layouts.app')

@section('title', 'Create Branch')
@section('page_title', 'Create New Branch')

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('branches.index') }}">Branches</a></li>
    <li class="breadcrumb-item active">Create</li>
@endsection

@section('content')
    <div class="erp-card p-4">
        <form action="{{ route('branches.store') }}" method="POST" data-loading>
            @csrf
            @include('modules.organization.branches._form')
            <div class="mt-4 d-flex gap-2">
                <button type="submit" class="btn btn-primary">Save Branch</button>
                <a href="{{ route('branches.index') }}" class="btn btn-outline-secondary">Cancel</a>
            </div>
        </form>
    </div>
@endsection
