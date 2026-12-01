@extends('layouts.app')

@section('title', 'Parcels & Tracking')
@section('page_title', 'Parcels & Shipment Registry')
@section('page_subtitle', 'Book, filter, import, export, and track shipments across all lifecycle states.')

@section('breadcrumbs')
    <li class="breadcrumb-item active">Parcels</li>
@endsection

@section('page_actions')
    @can('create', \App\Modules\Parcel\Models\Parcel::class)
        <a href="{{ route('parcels.create') }}" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg me-1"></i>New Booking</a>
        <a href="{{ route('parcels.bulk.create') }}" class="btn btn-outline-primary btn-sm"><i class="bi bi-layers me-1"></i>Bulk Booking</a>
        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#csvImportModal">
            <i class="bi bi-upload me-1"></i>CSV Import
        </button>
    @endcan
    <a href="{{ route('parcels.labels.bulk') }}" target="_blank" class="btn btn-outline-dark btn-sm"><i class="bi bi-printer me-1"></i>Bulk Labels</a>
    <a href="{{ route('parcels.export') }}" class="btn btn-outline-success btn-sm"><i class="bi bi-download me-1"></i>Export CSV</a>
@endsection

@section('content')
    @if (session('import_errors'))
        <div class="alert alert-warning small">
            <div class="fw-bold mb-1">CSV Import Row Notices:</div>
            <ul class="mb-0">
                @foreach (session('import_errors') as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="erp-card p-3 mb-3">
        <form method="GET" action="{{ route('parcels.index') }}" class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label small fw-semibold mb-1">Search</label>
                <input type="text" name="search" value="{{ request('search') }}" class="form-control form-control-sm" placeholder="Tracking #, invoice, phone, receiver...">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1">Status</label>
                <select name="status" class="form-select form-select-sm">
                    <option value="">All 23 Statuses</option>
                    @foreach ($statuses as $st)
                        <option value="{{ $st }}" @selected(request('status') === $st)>{{ $st }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1">Booking Type</label>
                <select name="booking_type" class="form-select form-select-sm">
                    <option value="">All Types</option>
                    @foreach (\App\Modules\Parcel\Models\Parcel::BOOKING_TYPES as $k => $lbl)
                        <option value="{{ $k }}" @selected(request('booking_type') === $k)>{{ $lbl }}</option>
                    @endforeach
                </select>
            </div>
            @if ($merchants->isNotEmpty())
                <div class="col-md-2">
                    <label class="form-label small fw-semibold mb-1">Merchant</label>
                    <select name="merchant_id" class="form-select form-select-sm">
                        <option value="">All Merchants</option>
                        @foreach ($merchants as $m)
                            <option value="{{ $m->id }}" @selected((int) request('merchant_id') === (int) $m->id)>{{ $m->business_name }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
            <div class="col-auto">
                <button type="submit" class="btn btn-sm btn-primary">Filter</button>
                <a href="{{ route('parcels.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>

    <div class="erp-card overflow-hidden">
        @if ($parcels->isEmpty())
            <x-empty-state icon="bi-box-seam" title="No parcels found" message="Create a single booking, bulk booking, or import via CSV." />
        @else
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                    <tr>
                        <th>Tracking #</th>
                        <th>Merchant / Sender</th>
                        <th>Receiver</th>
                        <th>Route</th>
                        <th>COD / Fee</th>
                        <th>Status</th>
                        <th class="text-end">Actions</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($parcels as $parcel)
                        <tr>
                            <td>
                                <a href="{{ route('parcels.show', $parcel) }}" class="fw-bold font-monospace text-decoration-none">{{ $parcel->tracking_number }}</a>
                                <div class="small text-muted">{{ $parcel->invoice_number ? 'INV: '.$parcel->invoice_number : ucfirst($parcel->booking_type) }}</div>
                            </td>
                            <td class="small">
                                <div class="fw-semibold">{{ $parcel->merchant?->business_name ?? $parcel->sender_name }}</div>
                                <div class="text-muted">{{ $parcel->sender_phone }}</div>
                            </td>
                            <td class="small">
                                <div class="fw-semibold">{{ $parcel->receiver_name }}</div>
                                <div class="text-muted">{{ $parcel->receiver_phone }}</div>
                            </td>
                            <td class="small">
                                <div>{{ $parcel->originBranch?->code }} &rarr; {{ $parcel->destinationBranch?->code ?? 'TBD' }}</div>
                                <div class="text-muted">{{ $parcel->weight_kg }} KG</div>
                            </td>
                            <td class="small">
                                <div class="fw-semibold">{{ config('erp.currency_symbol') }} {{ number_format((float) $parcel->cod_amount, 2) }}</div>
                                <div class="text-muted">Fee: {{ config('erp.currency_symbol') }} {{ number_format((float) ($parcel->charge?->total_charge ?? 0), 2) }}</div>
                            </td>
                            <td>
                                @php
                                    $stClass = match($parcel->current_status) {
                                        'Delivered' => 'text-bg-success',
                                        'Cancelled', 'Delivery Failed', 'Returned to Merchant' => 'text-bg-danger',
                                        'On Hold' => 'text-bg-warning',
                                        default => 'text-bg-primary-subtle text-primary border border-primary-subtle',
                                    };
                                @endphp
                                <span class="badge {{ $stClass }}">{{ $parcel->current_status }}</span>
                            </td>
                            <td class="text-end text-nowrap">
                                <a href="{{ route('parcels.show', $parcel) }}" class="btn btn-sm btn-outline-secondary">Track / Manage</a>
                                @can('print', $parcel)
                                    <a href="{{ route('parcels.label', $parcel) }}" target="_blank" class="btn btn-sm btn-outline-dark" title="Print Label"><i class="bi bi-printer"></i></a>
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="p-3 border-top">{{ $parcels->links() }}</div>
        @endif
    </div>

    {{-- CSV Import Modal --}}
    <div class="modal fade" id="csvImportModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form action="{{ route('parcels.import') }}" method="POST" enctype="multipart/form-data" data-loading>
                    @csrf
                    <div class="modal-header">
                        <h6 class="modal-title fw-bold">Import Parcels via CSV (Excel Compatible)</h6>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body small">
                        <p class="text-muted">Download the sample template, populate rows in Excel/LibreOffice, and save as CSV.</p>
                        <div class="mb-3">
                            <a href="{{ route('parcels.template') }}" class="btn btn-sm btn-outline-primary"><i class="bi bi-file-earmark-spreadsheet me-1"></i>Download CSV Template</a>
                        </div>
                        @if ($merchants->isNotEmpty())
                            <div class="mb-3">
                                <label class="form-label fw-semibold">Merchant (Optional)</label>
                                <select name="merchant_id" class="form-select form-select-sm">
                                    <option value="">Direct / Walk-In</option>
                                    @foreach ($merchants as $m)
                                        <option value="{{ $m->id }}">{{ $m->business_name }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @endif
                        <div class="mb-2">
                            <label class="form-label fw-semibold">CSV File *</label>
                            <input type="file" name="csv_file" class="form-control form-control-sm" accept=".csv,text/csv" required>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">Close</button>
                        <button type="submit" class="btn btn-sm btn-primary">Import Parcels</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection
