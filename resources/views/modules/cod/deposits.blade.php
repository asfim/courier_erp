@extends('layouts.app')

@section('title', 'Branch Cash Deposits')
@section('page_title', auth()->user()->hasRole('Delivery Man') ? 'My Cash Submissions' : 'Branch Cash Deposits & Handover')
@section('page_subtitle', 'Submit held COD cash to branch cashier and verify cash deposits against delivery collections.')

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('cod.index') }}">COD Collections</a></li>
    <li class="breadcrumb-item active">Cash Deposits</li>
@endsection

@section('page_actions')
    <a href="{{ route('cod.index') }}" class="btn btn-outline-secondary btn-sm">
        <i class="bi bi-list-ul me-1"></i>All COD Collections
    </a>
@endsection

@section('content')
    @php $sym = config('erp.currency_symbol', '৳'); @endphp

    @can('create', \App\Modules\Cod\Models\BranchCashDeposit::class)
        <div class="erp-card p-4 mb-4">
            <h6 class="fw-bold mb-3"><i class="bi bi-cash-stack me-2 text-primary"></i>Submit Held COD Cash Deposit</h6>
            @if ($pendingCollections->isEmpty())
                <div class="alert alert-light border mb-0 small text-muted">
                    You currently have no unsettled COD collections pending deposit.
                </div>
            @else
                <form method="POST" action="{{ route('cod.deposits.store') }}" id="depositForm">
                    @csrf
                    <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">

                    <div class="table-responsive border rounded mb-3">
                        <table class="table table-sm align-middle mb-0 small">
                            <thead class="table-light">
                                <tr>
                                    <th style="width: 36px;"><input type="checkbox" id="selectAllCod" class="form-check-input" checked></th>
                                    <th>Collection #</th>
                                    <th>Parcel Tracking #</th>
                                    <th>Branch</th>
                                    <th>Collected At</th>
                                    <th class="text-end">Amount</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($pendingCollections as $col)
                                    <tr>
                                        <td>
                                            <input type="checkbox" name="cod_collection_ids[]" value="{{ $col->id }}"
                                                data-amount="{{ $col->collected_amount }}"
                                                class="form-check-input cod-checkbox" checked>
                                        </td>
                                        <td class="font-monospace fw-semibold">{{ $col->collection_number }}</td>
                                        <td class="font-monospace">{{ $col->parcel?->tracking_number ?? '—' }}</td>
                                        <td>{{ $col->branch?->name ?? '—' }}</td>
                                        <td>{{ optional($col->collected_at)->format('d M Y, h:i A') }}</td>
                                        <td class="text-end fw-semibold">{{ $sym }} {{ number_format((float) $col->collected_amount, 2) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    <div class="row g-3 align-items-end">
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold">Receiving Branch</label>
                            <select name="branch_id" class="form-select form-select-sm" required>
                                @foreach ($branches as $br)
                                    <option value="{{ $br->id }}" @selected((int) auth()->user()->primary_branch_id === (int) $br->id)>{{ $br->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small fw-semibold">Declared Cash ({{ $sym }})</label>
                            <input type="number" step="0.01" min="0.01" name="declared_amount" id="declaredAmountInput"
                                value="{{ number_format((float) $pendingCollections->sum('collected_amount'), 2, '.', '') }}"
                                class="form-control form-control-sm fw-bold" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold">Slip / Reference No.</label>
                            <input type="text" name="payment_reference" class="form-control form-control-sm" placeholder="Cash slip / counter ref">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small fw-semibold">Notes</label>
                            <input type="text" name="notes" class="form-control form-control-sm" placeholder="Optional note">
                        </div>
                        <div class="col-md-2">
                            <button type="submit" class="btn btn-sm btn-success w-100">Submit Deposit</button>
                        </div>
                    </div>
                </form>
            @endif
        </div>
    @endcan

    <div class="erp-card p-3 mb-3">
        <form method="GET" action="{{ route('cod.deposits') }}" class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label small fw-semibold mb-1">Deposit Status</label>
                <select name="status" class="form-select form-select-sm">
                    <option value="">All Statuses</option>
                    <option value="submitted" @selected($status === 'submitted')>Submitted (Pending Verification)</option>
                    <option value="verified" @selected($status === 'verified')>Verified &amp; Reconciled</option>
                    <option value="rejected" @selected($status === 'rejected')>Rejected</option>
                </select>
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-sm btn-primary">Filter</button>
                <a href="{{ route('cod.deposits') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>

    <div class="erp-card overflow-hidden">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 small">
                <thead class="table-light">
                    <tr>
                        <th>Deposit #</th>
                        <th>Delivery Man</th>
                        <th>Branch</th>
                        <th>Collections</th>
                        <th class="text-end">Declared</th>
                        <th class="text-end">Verified</th>
                        <th class="text-end">Discrepancy</th>
                        <th>Status</th>
                        <th class="text-end">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($deposits as $dep)
                        <tr>
                            <td class="font-monospace fw-semibold">
                                {{ $dep->deposit_number }}
                                <div class="text-muted fw-normal">{{ optional($dep->submitted_at)->format('d M Y, h:i A') }}</div>
                            </td>
                            <td>{{ $dep->agent?->name ?? '—' }}</td>
                            <td>{{ $dep->branch?->name ?? '—' }}</td>
                            <td>{{ $dep->cod_collections_count }} parcels</td>
                            <td class="text-end">{{ $sym }} {{ number_format((float) $dep->declared_amount, 2) }}</td>
                            <td class="text-end">{{ $dep->verified_amount !== null ? $sym.' '.number_format((float) $dep->verified_amount, 2) : '—' }}</td>
                            <td class="text-end">
                                @if ((float) $dep->discrepancy_amount !== 0.0)
                                    <span class="badge text-bg-warning">{{ $sym }} {{ number_format((float) $dep->discrepancy_amount, 2) }}</span>
                                @else
                                    <span class="text-muted">0.00</span>
                                @endif
                            </td>
                            <td>
                                @php
                                    $cls = match ($dep->status) {
                                        'verified' => 'text-bg-success',
                                        'rejected' => 'text-bg-danger',
                                        default => 'text-bg-warning',
                                    };
                                @endphp
                                <span class="badge {{ $cls }}">{{ ucfirst($dep->status) }}</span>
                            </td>
                            <td class="text-end">
                                <a href="{{ route('cod.deposits.show', $dep) }}" class="btn btn-sm btn-outline-primary">View / Verify</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="text-center py-4 text-muted">No cash deposits found.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($deposits->hasPages())
            <div class="p-3 border-top">{{ $deposits->links() }}</div>
        @endif
    </div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const selectAll = document.getElementById('selectAllCod');
    const boxes = document.querySelectorAll('.cod-checkbox');
    const totalInput = document.getElementById('declaredAmountInput');
    if (!totalInput || boxes.length === 0) return;

    const recalc = () => {
        let sum = 0;
        boxes.forEach(cb => {
            if (cb.checked) sum += parseFloat(cb.dataset.amount || '0');
        });
        totalInput.value = sum.toFixed(2);
    };

    selectAll?.addEventListener('change', () => {
        boxes.forEach(cb => cb.checked = selectAll.checked);
        recalc();
    });
    boxes.forEach(cb => cb.addEventListener('change', recalc));
});
</script>
@endpush
