@extends('layouts.app')

@section('title', 'Edit Branch')
@section('page_title', 'Edit Branch: '.$branch->name)

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('branches.index') }}">Branches</a></li>
    <li class="breadcrumb-item active">Edit</li>
@endsection

@section('content')
    <div class="erp-card p-4">
        <form action="{{ route('branches.update', $branch) }}" method="POST" data-loading>
            @csrf
            @method('PUT')
            @include('modules.organization.branches._form', ['branch' => $branch])
            <div class="mt-4 d-flex gap-2">
                <button type="submit" class="btn btn-primary">Update Branch</button>
                <a href="{{ route('branches.show', $branch) }}" class="btn btn-outline-secondary">Cancel</a>
            </div>
        </form>
    </div>
@endsection
