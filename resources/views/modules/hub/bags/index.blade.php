@extends('layouts.app')

@section('title', 'Bags & Sacks')
@section('page_title', 'Bag & Sack Management')
@section('page_subtitle', 'Group sorted parcels into sealed bags with unique barcodes for hub and inter-branch linehaul.')

@section('breadcrumbs')
    <li class="breadcrumb-item active">Bags &amp; Sacks</li>
@endsection

@section('content')
    <div class="row g-4">
        <div class="col-lg-4">
            @can('hubs.create')
                <div class="erp-card p-4">
                    <h6 class="fw-bold mb-3">Create New Bag / Sack</h6>
                    <form action="{{ route('bags.store') }}" method="POST" data-loading>
                        @csrf
                        <div class="mb-2">
                            <label class="form-label small fw-semibold">Origin Branch</label>
                            <select name="origin_branch_id" class="form-select form-select-sm">
                                <option value="">None</option>
                                @foreach ($branches as $br)
                                    <option value="{{ $br->id }}">{{ $br->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="mb-2">
                            <label class="form-label small fw-semibold">Origin Hub</label>
                            <select name="origin_hub_id" class="form-select form-select-sm">
                                <option value="">None</option>
                                @foreach ($hubs as $h)
                                    <option value="{{ $h->id }}">{{ $h->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="mb-2">
                            <label class="form-label small fw-semibold">Destination Hub</label>
                            <select name="destination_hub_id" class="form-select form-select-sm">
                                <option value="">None</option>
                                @foreach ($hubs as $h)
                                    <option value="{{ $h->id }}">{{ $h->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="mb-2">
                            <label class="form-label small fw-semibold">Destination Branch</label>
                            <select name="destination_branch_id" class="form-select form-select-sm">
                                <option value="">None</option>
                                @foreach ($branches as $br)
                                    <option value="{{ $br->id }}">{{ $br->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-semibold">Seal Number (Optional)</label>
                            <input type="text" name="seal_number" class="form-control form-control-sm">
                        </div>
                        <button type="submit" class="btn btn-sm btn-primary w-100">Create Bag</button>
                    </form>
                </div>
            @endcan
        </div>

        <div class="col-lg-8">
            <div class="erp-card overflow-hidden">
                @if ($bags->isEmpty())
                    <x-empty-state icon="bi-bag-check" title="No bags created yet" />
                @else
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead><tr><th>Bag #</th><th>Origin</th><th>Destination</th><th>Parcels</th><th>Weight</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
                            <tbody>
                            @foreach ($bags as $bag)
                                <tr>
                                    <td><a href="{{ route('bags.show', $bag) }}" class="fw-bold font-monospace text-decoration-none">{{ $bag->bag_number }}</a></td>
                                    <td class="small">{{ $bag->originHub?->name ?? $bag->originBranch?->name ?? '—' }}</td>
                                    <td class="small">{{ $bag->destinationHub?->name ?? $bag->destinationBranch?->name ?? '—' }}</td>
                                    <td class="fw-semibold">{{ $bag->parcel_count }}</td>
                                    <td class="small">{{ $bag->total_weight_kg }} KG</td>
                                    <td><span class="badge {{ $bag->status === 'sealed' ? 'text-bg-success' : 'text-bg-warning' }}">{{ ucfirst($bag->status) }}</span></td>
                                    <td class="text-end"><a href="{{ route('bags.show', $bag) }}" class="btn btn-sm btn-outline-primary">Pack / View</a></td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="p-3 border-top">{{ $bags->links() }}</div>
                @endif
            </div>
        </div>
    </div>
@endsection
