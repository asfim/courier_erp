@extends('layouts.app')

@section('title', 'Cash Deposit '.$deposit->deposit_number)
@section('page_title', 'Deposit '.$deposit->deposit_number)
@section('page_subtitle', 'Agent: '.($deposit->agent?->name ?? 'N/A').' • Branch: '.($deposit->branch?->name ?? 'N/A'))

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('cod.index') }}">COD Collections</a></li>
    <li class="breadcrumb-item"><a href="{{ route('cod.deposits') }}">Cash Deposits</a></li>
    <li class="breadcrumb-item active">{{ $deposit->deposit_number }}</li>
@endsection

@section('page_actions')
    <a href="{{ route('cod.deposits') }}" class="btn btn-outline-secondary btn-sm">Back to Deposits</a>
@endsection

@section('content')
    @php $sym = config('erp.currency_symbol', '৳'); @endphp

    <div class="row g-3 mb-4">
        <div class="col-6 col-md-3"><div class="kpi-card"><div class="kpi-label">Declared Amount</div><div class="kpi-value mt-1">{{ $sym }} {{ number_format((float) $deposit->declared_amount, 2) }}</div></div></div>
        <div class="col-6 col-md-3"><div class="kpi-card"><div class="kpi-label">Verified Amount</div><div class="kpi-value mt-1 text-success">{{ $deposit->verified_amount !== null ? $sym.' '.number_format((float) $deposit->verified_amount, 2) : 'Pending' }}</div></div></div>
        <div class="col-6 col-md-3"><div class="kpi-card"><div class="kpi-label">Discrepancy</div><div class="kpi-value mt-1 {{ (float) $deposit->discrepancy_amount !== 0.0 ? 'text-warning' : 'text-muted' }}">{{ $sym }} {{ number_format((float) $deposit->discrepancy_amount, 2) }}</div></div></div>
        <div class="col-6 col-md-3">
            <div class="kpi-card">
                <div class="kpi-label">Status</div>
                <div class="mt-2">
                    <span class="badge {{ $deposit->status === 'verified' ? 'text-bg-success' : ($deposit->status === 'rejected' ? 'text-bg-danger' : 'text-bg-warning') }} fs-6">
                        {{ ucfirst($deposit->status) }}
                    </span>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-lg-5">
            <div class="erp-card p-4 mb-4">
                <h6 class="fw-bold mb-3">Deposit Summary</h6>
                <dl class="row small mb-0">
                    <dt class="col-5 text-muted">Deposit Number</dt>
                    <dd class="col-7 font-monospace fw-semibold">{{ $deposit->deposit_number }}</dd>
                    <dt class="col-5 text-muted">Company</dt>
                    <dd class="col-7">{{ $deposit->company?->name ?? '—' }}</dd>
                    <dt class="col-5 text-muted">Branch</dt>
                    <dd class="col-7">{{ $deposit->branch?->name ?? '—' }}</dd>
                    <dt class="col-5 text-muted">Delivery Agent</dt>
                    <dd class="col-7">{{ $deposit->agent?->name ?? '—' }}</dd>
                    <dt class="col-5 text-muted">Reference</dt>
                    <dd class="col-7">{{ $deposit->payment_reference ?: '—' }}</dd>
                    <dt class="col-5 text-muted">Submitted At</dt>
                    <dd class="col-7">{{ optional($deposit->submitted_at)->format('d M Y, h:i A') }}</dd>
                    <dt class="col-5 text-muted">Verified By</dt>
                    <dd class="col-7">{{ $deposit->verifier?->name ?? 'Pending' }}</dd>
                    <dt class="col-5 text-muted">Verified At</dt>
                    <dd class="col-7">{{ $deposit->verified_at ? $deposit->verified_at->format('d M Y, h:i A') : '—' }}</dd>
                    <dt class="col-5 text-muted">Notes</dt>
                    <dd class="col-7 mb-0">{{ $deposit->notes ?: '—' }}</dd>
                </dl>
            </div>

            @if ($deposit->status === 'submitted')
                @can('verify', $deposit)
                    <div class="erp-card p-4 mb-3 border-success">
                        <h6 class="fw-bold text-success mb-3"><i class="bi bi-check2-circle me-1"></i>Verify &amp; Receive Branch Cash</h6>
                        <form method="POST" action="{{ route('cod.deposits.verify', $deposit) }}">
                            @csrf
                            <input type="hidden" name="decision" value="approve">
                            <div class="mb-3">
                                <label class="form-label small fw-semibold">Verified Cash Count ({{ $sym }})</label>
                                <input type="number" step="0.01" min="0" name="verified_amount" value="{{ $deposit->declared_amount }}" class="form-control form-control-sm" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label small fw-semibold">Verification Remarks</label>
                                <input type="text" name="notes" class="form-control form-control-sm" placeholder="Cash counted and verified">
                            </div>
                            <button type="submit" class="btn btn-sm btn-success w-100">Approve &amp; Reconcile COD</button>
                        </form>
                    </div>
                @endcan

                @can('reject', $deposit)
                    <div class="erp-card p-4 border-danger">
                        <h6 class="fw-bold text-danger mb-3"><i class="bi bi-x-circle me-1"></i>Reject Deposit Submission</h6>
                        <form method="POST" action="{{ route('cod.deposits.verify', $deposit) }}">
                            @csrf
                            <input type="hidden" name="decision" value="reject">
                            <div class="mb-3">
                                <label class="form-label small fw-semibold">Rejection Reason</label>
                                <input type="text" name="notes" class="form-control form-control-sm" placeholder="Explain shortage or mismatch" required>
                            </div>
                            <button type="submit" class="btn btn-sm btn-outline-danger w-100">Reject Deposit &amp; Return to Agent Pending</button>
                        </form>
                    </div>
                @endcan
            @endif
        </div>

        <div class="col-lg-7">
            <div class="erp-card overflow-hidden">
                <div class="p-3 border-bottom d-flex justify-content-between align-items-center">
                    <h6 class="fw-bold mb-0">Included COD Collections ({{ $deposit->codCollections->count() }})</h6>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle mb-0 small">
                        <thead class="table-light">
                            <tr>
                                <th>Collection #</th>
                                <th>Parcel Tracking #</th>
                                <th>Merchant</th>
                                <th class="text-end">Collected</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($deposit->codCollections as $col)
                                <tr>
                                    <td class="font-monospace fw-semibold">{{ $col->collection_number }}</td>
                                    <td class="font-monospace">
                                        @if ($col->parcel)
                                            <a href="{{ route('parcels.show', $col->parcel) }}" class="text-decoration-none">{{ $col->parcel->tracking_number }}</a>
                                        @endif
                                    </td>
                                    <td>{{ $col->merchant?->business_name ?? 'Walk-in' }}</td>
                                    <td class="text-end fw-semibold">{{ $sym }} {{ number_format((float) $col->collected_amount, 2) }}</td>
                                    <td><span class="badge text-bg-secondary">{{ str($col->reconciliation_status)->replace('_', ' ')->title() }}</span></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endsection
