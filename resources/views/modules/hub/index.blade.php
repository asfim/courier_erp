@extends('layouts.app')

@section('title', 'Hubs & Sorting Centers')
@section('page_title', 'Logistics Hubs & Sorting Centers')
@section('page_subtitle', 'Manage Main, Regional, Sorting, and Destination hubs, hub staff, and live hub stock.')

@section('breadcrumbs')
    <li class="breadcrumb-item active">Hubs</li>
@endsection

@section('page_actions')
    <a href="{{ route('hubs.discrepancies') }}" class="btn btn-outline-danger btn-sm"><i class="bi bi-exclamation-diamond me-1"></i>Missing / Damaged Report</a>
    @can('create', \App\Modules\Hub\Models\Hub::class)
        <a href="{{ route('hubs.create') }}" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg me-1"></i>New Hub</a>
    @endcan
@endsection

@section('content')
    <div class="erp-card overflow-hidden">
        @if ($hubs->isEmpty())
            <x-empty-state icon="bi-building-gear" title="No hubs found" message="Create your central sorting hub or regional hubs." />
        @else
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead><tr><th>Hub</th><th>Type</th><th>Linked Branch</th><th>Manager</th><th>Stock Parcels</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
                    <tbody>
                    @foreach ($hubs as $hub)
                        <tr>
                            <td>
                                <div class="fw-semibold">{{ $hub->name }}</div>
                                <div class="small text-muted font-monospace">{{ $hub->code }} &bull; {{ $hub->district ?? 'N/A' }}</div>
                            </td>
                            <td><span class="badge text-bg-light border text-dark">{{ \App\Modules\Hub\Models\Hub::TYPES[$hub->hub_type] ?? $hub->hub_type }}</span></td>
                            <td class="small">{{ $hub->branch?->name ?? 'Independent' }}</td>
                            <td class="small">{{ $hub->manager?->name ?? 'Unassigned' }}</td>
                            <td class="fw-bold text-primary">{{ $hub->current_parcels_count }}</td>
                            <td><span class="badge {{ $hub->status === 'active' ? 'text-bg-success' : 'text-bg-secondary' }}">{{ ucfirst($hub->status) }}</span></td>
                            <td class="text-end">
                                <a href="{{ route('hubs.show', $hub) }}" class="btn btn-sm btn-outline-secondary">Stock &amp; Staff</a>
                                @can('update', $hub)
                                    <a href="{{ route('hubs.edit', $hub) }}" class="btn btn-sm btn-outline-primary">Edit</a>
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="p-3 border-top">{{ $hubs->links() }}</div>
        @endif
    </div>
@endsection
