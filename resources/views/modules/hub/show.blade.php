@extends('layouts.app')

@section('title', $hub->name)
@section('page_title', $hub->name)
@section('page_subtitle', $hub->code.' • '.(\App\Modules\Hub\Models\Hub::TYPES[$hub->hub_type] ?? $hub->hub_type).' • Live Hub Stock')

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('hubs.index') }}">Hubs</a></li>
    <li class="breadcrumb-item active">{{ $hub->code }}</li>
@endsection

@section('page_actions')
    <a href="{{ route('scans.index') }}" class="btn btn-sm btn-primary"><i class="bi bi-upc-scan me-1"></i>Open Scanner</a>
    @can('update', $hub)
        <a href="{{ route('hubs.edit', $hub) }}" class="btn btn-sm btn-outline-secondary">Edit Hub</a>
    @endcan
@endsection

@section('content')
    <div class="row g-4">
        <div class="col-lg-4">
            <div class="erp-card p-4 mb-4">
                <h6 class="fw-bold mb-3">Hub Details</h6>
                <dl class="row small mb-0">
                    <dt class="col-4 text-muted">Manager</dt><dd class="col-8">{{ $hub->manager?->name ?? 'Unassigned' }}</dd>
                    <dt class="col-4 text-muted">Branch</dt><dd class="col-8">{{ $hub->branch?->name ?? 'Independent' }}</dd>
                    <dt class="col-4 text-muted">District</dt><dd class="col-8">{{ $hub->district ?? '—' }}</dd>
                    <dt class="col-4 text-muted">Address</dt><dd class="col-8 mb-0">{{ $hub->address ?? '—' }}</dd>
                </dl>
            </div>

            @can('update', $hub)
                <div class="erp-card p-4">
                    <h6 class="fw-bold mb-3">Hub Staff ({{ $hub->staff->count() }})</h6>
                    <ul class="list-group list-group-flush small mb-3">
                        @forelse ($hub->staff as $st)
                            <li class="list-group-item px-0 d-flex justify-content-between">
                                <span>{{ $st->name }}</span>
                                <span class="text-muted">{{ $st->pivot->role_title }}</span>
                            </li>
                        @empty
                            <li class="list-group-item px-0 text-muted">No staff assigned yet.</li>
                        @endforelse
                    </ul>
                    <form action="{{ route('hubs.assign-staff', $hub) }}" method="POST" class="row g-2">
                        @csrf
                        <div class="col-12">
                            <select name="user_id" class="form-select form-select-sm" required>
                                <option value="">Assign Staff Member...</option>
                                @foreach ($candidateStaff as $c)
                                    <option value="{{ $c->id }}">{{ $c->name }} ({{ $c->email }})</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-8"><input type="text" name="role_title" class="form-control form-control-sm" placeholder="Sorting Operator"></div>
                        <div class="col-4"><button type="submit" class="btn btn-sm btn-primary w-100">Assign</button></div>
                    </form>
                </div>
            @endcan
        </div>

        <div class="col-lg-8">
            <div class="erp-card overflow-hidden mb-4">
                <div class="p-3 border-bottom"><h6 class="fw-bold mb-0">Live Hub Stock Report ({{ $stockParcels->total() }} Parcels)</h6></div>
                <div class="table-responsive">
                    <table class="table table-hover table-sm mb-0">
                        <thead><tr><th>Tracking #</th><th>Origin</th><th>Destination</th><th>Weight</th><th>Status</th></tr></thead>
                        <tbody>
                        @forelse ($stockParcels as $p)
                            <tr>
                                <td><a href="{{ route('parcels.show', $p) }}" class="fw-semibold font-monospace text-decoration-none">{{ $p->tracking_number }}</a></td>
                                <td class="small">{{ $p->originBranch?->code }}</td>
                                <td class="small">{{ $p->destinationBranch?->code }}</td>
                                <td class="small">{{ $p->weight_kg }} KG</td>
                                <td><span class="badge text-bg-light border text-dark">{{ $p->current_status }}</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center text-muted py-3">No parcels currently in hub stock.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="p-3 border-top">{{ $stockParcels->links() }}</div>
            </div>

            <div class="erp-card overflow-hidden">
                <div class="p-3 border-bottom"><h6 class="fw-bold mb-0">Recent Hub Receipts</h6></div>
                <div class="table-responsive">
                    <table class="table table-sm mb-0">
                        <thead><tr><th>Time</th><th>Tracking #</th><th>Condition</th><th>Received By</th></tr></thead>
                        <tbody>
                        @forelse ($recentReceipts as $rec)
                            <tr>
                                <td class="small">{{ $rec->received_at?->format('d M, H:i') }}</td>
                                <td class="small font-monospace">{{ $rec->parcel?->tracking_number }}</td>
                                <td><span class="badge {{ $rec->condition === 'good' ? 'text-bg-success' : 'text-bg-danger' }}">{{ ucfirst($rec->condition) }}</span></td>
                                <td class="small">{{ $rec->receiver?->name }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-center text-muted py-3">No receipts recorded yet.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endsection
