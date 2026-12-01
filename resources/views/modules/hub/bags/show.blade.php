@extends('layouts.app')

@section('title', 'Bag '.$bag->bag_number)
@section('page_title', $bag->bag_number)
@section('page_subtitle', 'Status: '.ucfirst($bag->status).' • Parcels: '.$bag->parcel_count.' • Total Weight: '.$bag->total_weight_kg.' KG')

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('bags.index') }}">Bags</a></li>
    <li class="breadcrumb-item active">{{ $bag->bag_number }}</li>
@endsection

@section('page_actions')
    @if ($bag->status === 'open' && $bag->parcel_count > 0)
        @can('hubs.edit')
            <form action="{{ route('bags.seal', $bag) }}" method="POST">
                @csrf
                <button type="submit" class="btn btn-sm btn-success"><i class="bi bi-lock me-1"></i>Seal Bag</button>
            </form>
        @endcan
    @endif
@endsection

@section('content')
    <div class="row g-4">
        <div class="col-lg-5">
            <div class="erp-card p-4 mb-4 text-center">
                <div class="mb-2">{!! $barcodeSvg !!}</div>
                <div class="fw-bold font-monospace mb-2">{{ $bag->bag_number }}</div>
                <div class="d-inline-block">{!! $qrSvg !!}</div>
                <div class="small text-muted mt-2">
                    Origin: {{ $bag->originHub?->name ?? $bag->originBranch?->name ?? 'N/A' }} &rarr;
                    Dest: {{ $bag->destinationHub?->name ?? $bag->destinationBranch?->name ?? 'N/A' }}
                </div>
            </div>

            @if ($bag->status === 'open')
                @can('hubs.edit')
                    <div class="erp-card p-4">
                        <h6 class="fw-bold mb-3">Scan / Add Parcel to Bag</h6>
                        <form action="{{ route('bags.add-parcel', $bag) }}" method="POST">
                            @csrf
                            <div class="input-group">
                                <input type="text" name="tracking_number" class="form-control font-monospace" placeholder="Scan CRW-..." required autofocus>
                                <button type="submit" class="btn btn-primary">Add Parcel</button>
                            </div>
                        </form>
                    </div>
                @endcan
            @endif
        </div>

        <div class="col-lg-7">
            <div class="erp-card overflow-hidden">
                <div class="p-3 border-bottom"><h6 class="fw-bold mb-0">Bag Contents ({{ $bag->parcels->count() }})</h6></div>
                <div class="table-responsive">
                    <table class="table table-sm mb-0">
                        <thead><tr><th>Tracking #</th><th>Receiver</th><th>Weight</th><th>Status</th></tr></thead>
                        <tbody>
                        @forelse ($bag->parcels as $p)
                            <tr>
                                <td><a href="{{ route('parcels.show', $p) }}" class="font-monospace fw-semibold text-decoration-none">{{ $p->tracking_number }}</a></td>
                                <td class="small">{{ $p->receiver_name }}</td>
                                <td class="small">{{ $p->weight_kg }} KG</td>
                                <td><span class="badge text-bg-light border text-dark">{{ $p->current_status }}</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-center text-muted py-3">Bag is empty. Scan tracking numbers to pack.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endsection
