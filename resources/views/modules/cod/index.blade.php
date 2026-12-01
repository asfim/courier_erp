@extends('layouts.app')

@section('title', 'COD Collections & Reconciliation')
@section('page_title', 'COD Collections & Reconciliation')
@section('page_subtitle', 'Track Cash-on-Delivery collections from delivery confirmation through branch deposits and adjustments.')

@section('breadcrumbs')
    <li class="breadcrumb-item active">COD Collections</li>
@endsection

@section('page_actions')
    <a href="{{ route('cod.deposits') }}" class="btn btn-primary btn-sm">
        <i class="bi bi-safe2 me-1"></i>Cash Deposits
    </a>
    @can('export', \App\Modules\Cod\Models\CodCollection::class)
        <a href="{{ route('cod.export') }}" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-download me-1"></i>Export CSV
        </a>
    @endcan
@endsection

@section('content')
    @php $sym = config('erp.currency_symbol', '৳'); @endphp

    <div class="row g-3 mb-4">
        <div class="col-6 col-md-3 col-xl"><div class="kpi-card"><div class="kpi-label">Total COD Collected</div><div class="kpi-value mt-1">{{ $sym }} {{ number_format($summary['total_collected'], 2) }}</div></div></div>
        <div class="col-6 col-md-3 col-xl"><div class="kpi-card"><div class="kpi-label">Held by Agents</div><div class="kpi-value mt-1 text-danger">{{ $sym }} {{ number_format($summary['pending_deposit'], 2) }}</div></div></div>
        <div class="col-6 col-md-3 col-xl"><div class="kpi-card"><div class="kpi-label">Awaiting Verification</div><div class="kpi-value mt-1 text-warning">{{ $sym }} {{ number_format($summary['deposited'], 2) }}</div></div></div>
        <div class="col-6 col-md-3 col-xl"><div class="kpi-card"><div class="kpi-label">Reconciled Cash</div><div class="kpi-value mt-1 text-success">{{ $sym }} {{ number_format($summary['reconciled'], 2) }}</div></div></div>
        <div class="col-12 col-md-3 col-xl"><div class="kpi-card"><div class="kpi-label">Net Adjustments</div><div class="kpi-value mt-1 text-info">{{ $sym }} {{ number_format($summary['adjusted_net'], 2) }}</div></div></div>
    </div>

    <div class="erp-card p-3 mb-4">
        <form method="GET" action="{{ route('cod.index') }}" class="row g-2 align-items-end">
            <div class="col-md-4">
                <label class="form-label small fw-semibold mb-1">Search</label>
                <input type="text" name="search" value="{{ $search }}" class="form-control form-control-sm" placeholder="Collection # or Parcel Tracking #">
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label small fw-semibold mb-1">Reconciliation Status</label>
                <select name="status" class="form-select form-select-sm">
                    <option value="">All Statuses</option>
                    @foreach (['pending_deposit' => 'Pending Agent Deposit', 'deposited' => 'Submitted to Branch', 'reconciled' => 'Reconciled', 'adjusted' => 'Adjusted', 'refunded' => 'Refunded'] as $key => $label)
                        <option value="{{ $key }}" @selected($status === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            @if ($branches->count() > 1)
                <div class="col-6 col-md-3">
                    <label class="form-label small fw-semibold mb-1">Branch</label>
                    <select name="branch_id" class="form-select form-select-sm">
                        <option value="">All Authorized Branches</option>
                        @foreach ($branches as $br)
                            <option value="{{ $br->id }}" @selected((int) $branchId === (int) $br->id)>{{ $br->name }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
            <div class="col-auto">
                <button type="submit" class="btn btn-sm btn-primary px-3"><i class="bi bi-funnel me-1"></i>Filter</button>
                <a href="{{ route('cod.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>

    <div class="erp-card overflow-hidden">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 small">
                <thead class="table-light">
                    <tr>
                        <th>Collection #</th>
                        <th>Parcel / Merchant</th>
                        <th>Branch &amp; Agent</th>
                        <th class="text-end">Expected</th>
                        <th class="text-end">Collected</th>
                        <th class="text-end">Adjusted</th>
                        <th>Status / Deposit</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($collections as $col)
                        <tr>
                            <td class="font-monospace fw-semibold">
                                {{ $col->collection_number }}
                                <div class="text-muted fw-normal">{{ optional($col->collected_at)->format('d M Y, h:i A') }}</div>
                            </td>
                            <td>
                                @if ($col->parcel)
                                    <a href="{{ route('parcels.show', $col->parcel) }}" class="fw-semibold text-decoration-none font-monospace">{{ $col->parcel->tracking_number }}</a>
                                @endif
                                <div class="text-muted">{{ $col->merchant?->business_name ?? 'Walk-in' }}</div>
                            </td>
                            <td>
                                <div>{{ $col->branch?->name ?? '—' }}</div>
                                <div class="text-muted">{{ $col->agent?->name ?? '—' }}</div>
                            </td>
                            <td class="text-end">{{ $sym }} {{ number_format((float) $col->expected_amount, 2) }}</td>
                            <td class="text-end fw-semibold">{{ $sym }} {{ number_format((float) $col->collected_amount, 2) }}</td>
                            <td class="text-end">
                                @if ((float) $col->adjusted_amount !== 0.0)
                                    <span class="badge text-bg-info">{{ $sym }} {{ number_format((float) $col->adjusted_amount, 2) }}</span>
                                @else
                                    <span class="text-muted">0.00</span>
                                @endif
                            </td>
                            <td>
                                @php
                                    $badge = match ($col->reconciliation_status) {
                                        'reconciled' => 'text-bg-success',
                                        'deposited' => 'text-bg-warning',
                                        'adjusted' => 'text-bg-info',
                                        'refunded' => 'text-bg-secondary',
                                        default => 'text-bg-danger',
                                    };
                                @endphp
                                <span class="badge {{ $badge }}">{{ str($col->reconciliation_status)->replace('_', ' ')->title() }}</span>
                                @if ($col->deposit)
                                    <div class="mt-1">
                                        <a href="{{ route('cod.deposits.show', $col->deposit) }}" class="font-monospace text-decoration-none">{{ $col->deposit->deposit_number }}</a>
                                    </div>
                                @endif
                            </td>
                            <td class="text-end">
                                @can('adjust', $col)
                                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="collapse" data-bs-target="#adjForm{{ $col->id }}">
                                        Adjust
                                    </button>
                                @else
                                    <span class="text-muted">—</span>
                                @endcan
                            </td>
                        </tr>
                        @can('adjust', $col)
                            <tr class="collapse bg-light" id="adjForm{{ $col->id }}">
                                <td colspan="8" class="p-3">
                                    <form method="POST" action="{{ route('cod.adjust', $col) }}" class="row g-2 align-items-end">
                                        @csrf
                                        <div class="col-md-2">
                                            <label class="form-label small fw-semibold mb-1">Adjustment Type</label>
                                            <select name="adjustment_type" class="form-select form-select-sm" required>
                                                <option value="shortage">Shortage (-)</option>
                                                <option value="excess">Excess (+)</option>
                                                <option value="waiver">Waiver (+)</option>
                                                <option value="refund">Refund (-)</option>
                                            </select>
                                        </div>
                                        <div class="col-md-2">
                                            <label class="form-label small fw-semibold mb-1">Amount ({{ $sym }})</label>
                                            <input type="number" step="0.01" min="0.01" name="amount" class="form-control form-control-sm" required>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label small fw-semibold mb-1">Audit Reason</label>
                                            <input type="text" name="reason" class="form-control form-control-sm" placeholder="Describe discrepancy or approval reference" required>
                                        </div>
                                        <div class="col-md-2">
                                            <button type="submit" class="btn btn-sm btn-primary w-100">Save Adjustment</button>
                                        </div>
                                    </form>
                                    @if ($col->adjustments->isNotEmpty())
                                        <div class="mt-2 pt-2 border-top small text-muted">
                                            <strong>Previous Adjustments:</strong>
                                            @foreach ($col->adjustments as $adj)
                                                <span class="me-3">{{ ucfirst($adj->adjustment_type) }} {{ $sym }}{{ $adj->amount }} ({{ $adj->reason }} &mdash; {{ $adj->creator?->name }})</span>
                                            @endforeach
                                        </div>
                                    @endif
                                </td>
                            </tr>
                        @endcan
                    @empty
                        <tr>
                            <td colspan="8" class="text-center py-4 text-muted">No COD collection records found in your authorized scope.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($collections->hasPages())
            <div class="p-3 border-top">{{ $collections->links() }}</div>
        @endif
    </div>
@endsection
