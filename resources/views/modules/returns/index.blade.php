@extends('layouts.app')

@section('title', 'Returns & Exchanges')
@section('page_title', 'Return, Exchange & Reverse Logistics')
@section('page_subtitle', 'Manage return requests, approvals, reverse transit, return-to-merchant handovers, and exchange replacements.')

@section('breadcrumbs')
    <li class="breadcrumb-item active">Returns &amp; Exchanges</li>
@endsection

@section('page_actions')
    @can('create', \App\Modules\ReturnExchange\Models\ReturnRequest::class)
        <a href="{{ route('returns.create') }}" class="btn btn-primary btn-sm">
            <i class="bi bi-plus-lg me-1"></i>New Return / Exchange
        </a>
    @endcan
@endsection

@section('content')
    @php $sym = config('erp.currency_symbol', '৳'); @endphp

    <div class="row g-3 mb-4">
        <div class="col-6 col-md"><div class="kpi-card"><div class="kpi-label">Pending Approval</div><div class="kpi-value mt-1 text-warning">{{ $stats['requested'] }}</div></div></div>
        <div class="col-6 col-md"><div class="kpi-card"><div class="kpi-label">Return in Transit</div><div class="kpi-value mt-1 text-primary">{{ $stats['in_transit'] }}</div></div></div>
        <div class="col-6 col-md"><div class="kpi-card"><div class="kpi-label">At Origin Branch</div><div class="kpi-value mt-1 text-info">{{ $stats['returned_to_branch'] }}</div></div></div>
        <div class="col-6 col-md"><div class="kpi-card"><div class="kpi-label">Returned to Merchant</div><div class="kpi-value mt-1 text-success">{{ $stats['returned_to_merchant'] }}</div></div></div>
        <div class="col-12 col-md"><div class="kpi-card"><div class="kpi-label">Open Exchanges</div><div class="kpi-value mt-1 text-dark">{{ $stats['exchanges_open'] }}</div></div></div>
    </div>

    <div class="erp-card p-3 mb-4">
        <form method="GET" action="{{ route('returns.index') }}" class="row g-2 align-items-end">
            <div class="col-md-4">
                <label class="form-label small fw-semibold mb-1">Search</label>
                <input type="text" name="search" value="{{ $search }}" class="form-control form-control-sm" placeholder="Return # or Tracking #">
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold mb-1">Return Status</label>
                <select name="status" class="form-select form-select-sm">
                    <option value="">All Statuses</option>
                    @foreach (\App\Modules\ReturnExchange\Models\ReturnRequest::STATUSES as $k => $lbl)
                        <option value="{{ $k }}" @selected($status === $k)>{{ $lbl }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-sm btn-primary px-3">Filter</button>
                <a href="{{ route('returns.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>

    <ul class="nav nav-tabs mb-3" role="tablist">
        <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tabReturns" type="button">Return Requests ({{ $returns->total() }})</button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabExchanges" type="button">Exchange Orders ({{ $exchanges->total() }})</button></li>
    </ul>

    <div class="tab-content">
        <div class="tab-pane fade show active" id="tabReturns">
            <div class="erp-card overflow-hidden">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 small">
                        <thead class="table-light">
                            <tr>
                                <th>Return #</th>
                                <th>Parcel / Merchant</th>
                                <th>Type &amp; Reason</th>
                                <th>Branch / Agent</th>
                                <th class="text-end">Return Fee</th>
                                <th>Status</th>
                                <th class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($returns as $ret)
                                <tr>
                                    <td class="font-monospace fw-semibold">
                                        <a href="{{ route('returns.show', $ret) }}" class="text-decoration-none">{{ $ret->return_number }}</a>
                                        <div class="text-muted fw-normal">{{ optional($ret->requested_at)->format('d M Y, h:i A') }}</div>
                                    </td>
                                    <td>
                                        @if ($ret->parcel)
                                            <a href="{{ route('parcels.show', $ret->parcel) }}" class="font-monospace fw-semibold text-decoration-none">{{ $ret->parcel->tracking_number }}</a>
                                        @endif
                                        <div class="text-muted">{{ $ret->merchant?->business_name ?? 'Direct' }}</div>
                                    </td>
                                    <td>
                                        <div class="fw-semibold">{{ \App\Modules\ReturnExchange\Models\ReturnRequest::TYPES[$ret->return_type] ?? $ret->return_type }}</div>
                                        <div class="text-muted">{{ \App\Modules\ReturnExchange\Models\ReturnRequest::REASONS[$ret->reason_code] ?? $ret->reason_code }}</div>
                                    </td>
                                    <td>
                                        <div>{{ $ret->branch?->name ?? '—' }}</div>
                                        <div class="text-muted">{{ $ret->assignedAgent?->name ?? 'Unassigned' }}</div>
                                    </td>
                                    <td class="text-end">{{ $sym }} {{ number_format((float) $ret->return_charge, 2) }}</td>
                                    <td>
                                        @php
                                            $cls = match ($ret->status) {
                                                'returned_to_merchant' => 'text-bg-success',
                                                'rejected', 'cancelled' => 'text-bg-danger',
                                                'in_transit', 'returned_to_branch' => 'text-bg-primary',
                                                'approved' => 'text-bg-info',
                                                default => 'text-bg-warning',
                                            };
                                        @endphp
                                        <span class="badge {{ $cls }}">{{ \App\Modules\ReturnExchange\Models\ReturnRequest::STATUSES[$ret->status] ?? $ret->status }}</span>
                                    </td>
                                    <td class="text-end">
                                        <a href="{{ route('returns.show', $ret) }}" class="btn btn-sm btn-outline-primary">Manage</a>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="text-center py-4 text-muted">No return requests found.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($returns->hasPages())
                    <div class="p-3 border-top">{{ $returns->links() }}</div>
                @endif
            </div>
        </div>

        <div class="tab-pane fade" id="tabExchanges">
            <div class="erp-card overflow-hidden">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 small">
                        <thead class="table-light">
                            <tr>
                                <th>Exchange #</th>
                                <th>Original Parcel</th>
                                <th>Replacement Parcel</th>
                                <th>Merchant</th>
                                <th class="text-end">COD Diff</th>
                                <th class="text-end">Fee</th>
                                <th>Status</th>
                                <th class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($exchanges as $exc)
                                <tr>
                                    <td class="font-monospace fw-semibold">
                                        <a href="{{ route('returns.exchanges.show', $exc) }}" class="text-decoration-none">{{ $exc->exchange_number }}</a>
                                    </td>
                                    <td class="font-monospace">{{ $exc->originalParcel?->tracking_number ?? '—' }}</td>
                                    <td class="font-monospace">{{ $exc->replacementParcel?->tracking_number ?? 'Pending Booking' }}</td>
                                    <td>{{ $exc->merchant?->business_name ?? 'Direct' }}</td>
                                    <td class="text-end">{{ $sym }} {{ number_format((float) $exc->cod_difference_amount, 2) }}</td>
                                    <td class="text-end">{{ $sym }} {{ number_format((float) $exc->exchange_charge, 2) }}</td>
                                    <td><span class="badge {{ $exc->status === 'completed' ? 'text-bg-success' : ($exc->status === 'rejected' ? 'text-bg-danger' : 'text-bg-primary') }}">{{ \App\Modules\ReturnExchange\Models\ExchangeOrder::STATUSES[$exc->status] ?? $exc->status }}</span></td>
                                    <td class="text-end"><a href="{{ route('returns.exchanges.show', $exc) }}" class="btn btn-sm btn-outline-primary">Details</a></td>
                                </tr>
                            @empty
                                <tr><td colspan="8" class="text-center py-4 text-muted">No exchange orders found.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($exchanges->hasPages())
                    <div class="p-3 border-top">{{ $exchanges->links() }}</div>
                @endif
            </div>
        </div>
    </div>
@endsection
