@extends('layouts.app')

@section('title', 'Settlement '.$settlement->settlement_number)
@section('page_title', $settlement->settlement_number)
@section('page_subtitle', ($settlement->merchant?->business_name ?? 'Merchant').' • Cycle: '.ucfirst(str_replace('_', ' ', $settlement->cycle)))

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('settlements.index') }}">Settlements</a></li>
    <li class="breadcrumb-item active">{{ $settlement->settlement_number }}</li>
@endsection

@section('page_actions')
    <a href="{{ route('settlements.index') }}" class="btn btn-outline-secondary btn-sm">Back to Settlements</a>
    @can('print', $settlement)
        <a href="{{ route('settlements.statement', $settlement) }}" target="_blank" class="btn btn-outline-primary btn-sm">
            <i class="bi bi-printer me-1"></i>Printable Statement
        </a>
    @endcan
@endsection

@section('content')
    @php $sym = config('erp.currency_symbol', '৳'); @endphp

    <div class="row g-3 mb-4">
        <div class="col-6 col-md-3 col-xl"><div class="kpi-card"><div class="kpi-label">Gross COD</div><div class="kpi-value mt-1">{{ $sym }} {{ number_format((float) $settlement->total_cod, 2) }}</div></div></div>
        <div class="col-6 col-md-3 col-xl"><div class="kpi-card"><div class="kpi-label">Total Charges</div><div class="kpi-value mt-1 text-muted">{{ $sym }} {{ number_format((float) $settlement->delivery_charges + (float) $settlement->cod_charges + (float) $settlement->other_charges, 2) }}</div></div></div>
        <div class="col-6 col-md-3 col-xl"><div class="kpi-card"><div class="kpi-label">Net Payable</div><div class="kpi-value mt-1">{{ $sym }} {{ number_format((float) $settlement->net_payable, 2) }}</div></div></div>
        <div class="col-6 col-md-3 col-xl"><div class="kpi-card"><div class="kpi-label">Paid Amount</div><div class="kpi-value mt-1 text-success">{{ $sym }} {{ number_format((float) $settlement->paid_amount, 2) }}</div></div></div>
        <div class="col-6 col-md-3 col-xl"><div class="kpi-card"><div class="kpi-label">Remaining Due</div><div class="kpi-value mt-1 text-danger">{{ $sym }} {{ number_format((float) $settlement->remaining_amount, 2) }}</div></div></div>
        <div class="col-6 col-md-3 col-xl">
            <div class="kpi-card">
                <div class="kpi-label">Status</div>
                <div class="mt-2">
                    <span class="badge {{ $settlement->status === 'completed' ? 'text-bg-success' : ($settlement->status === 'rejected' || $settlement->status === 'reversed' ? 'text-bg-danger' : 'text-bg-primary') }} fs-6">
                        {{ \App\Modules\Settlement\Models\MerchantSettlement::STATUSES[$settlement->status] ?? ucfirst($settlement->status) }}
                    </span>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-lg-5">
            <div class="erp-card p-4 mb-4">
                <h6 class="fw-bold mb-3">Settlement Summary</h6>
                <dl class="row small mb-0">
                    <dt class="col-5 text-muted">Merchant</dt>
                    <dd class="col-7 fw-semibold">
                        <a href="{{ route('settlements.wallet', $settlement->merchant) }}" class="text-decoration-none">{{ $settlement->merchant?->business_name }}</a>
                    </dd>
                    <dt class="col-5 text-muted">Wallet Available</dt>
                    <dd class="col-7">{{ $sym }} {{ number_format((float) $wallet->available_balance, 2) }}</dd>
                    <dt class="col-5 text-muted">Payment Method</dt>
                    <dd class="col-7">{{ \App\Modules\Settlement\Models\MerchantSettlement::PAYMENT_METHODS[$settlement->payment_method] ?? $settlement->payment_method }}</dd>
                    <dt class="col-5 text-muted">Created By</dt>
                    <dd class="col-7">{{ $settlement->creator?->name ?? '—' }} ({{ $settlement->created_at->format('d M Y, h:i A') }})</dd>
                    <dt class="col-5 text-muted">Approved By</dt>
                    <dd class="col-7">{{ $settlement->approver ? $settlement->approver->name.' ('.optional($settlement->approved_at)->format('d M Y').')' : 'Pending' }}</dd>
                    <dt class="col-5 text-muted">Adjustments</dt>
                    <dd class="col-7">{{ $sym }} {{ number_format((float) $settlement->adjustments, 2) }}</dd>
                    <dt class="col-5 text-muted">Notes</dt>
                    <dd class="col-7 mb-0">{{ $settlement->notes ?: '—' }}</dd>
                </dl>
            </div>

            @if ($settlement->status === 'pending_approval')
                @can('approve', $settlement)
                    <div class="erp-card p-4 mb-3 border-success">
                        <h6 class="fw-bold text-success mb-2">Approve Settlement Batch</h6>
                        <p class="small text-muted mb-3">Approving enables payout recording against this batch.</p>
                        <form method="POST" action="{{ route('settlements.approve', $settlement) }}">
                            @csrf
                            <button type="submit" class="btn btn-sm btn-success w-100">Approve Settlement</button>
                        </form>
                    </div>
                @endcan

                @can('reject', $settlement)
                    <div class="erp-card p-4 mb-3 border-danger">
                        <h6 class="fw-bold text-danger mb-2">Reject Settlement Batch</h6>
                        <form method="POST" action="{{ route('settlements.reject', $settlement) }}">
                            @csrf
                            <div class="mb-2">
                                <label class="form-label small fw-semibold">Rejection Reason</label>
                                <input type="text" name="reason" class="form-control form-control-sm" placeholder="Reason for rejection" required>
                            </div>
                            <button type="submit" class="btn btn-sm btn-outline-danger w-100">Reject &amp; Release Wallet Funds</button>
                        </form>
                    </div>
                @endcan
            @endif

            @if (in_array($settlement->status, ['approved', 'partially_paid'], true))
                @can('pay', $settlement)
                    <div class="erp-card p-4 mb-3 border-primary">
                        <h6 class="fw-bold text-primary mb-3"><i class="bi bi-bank me-1"></i>Record Merchant Payout</h6>
                        <form method="POST" action="{{ route('settlements.pay', $settlement) }}">
                            @csrf
                            <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                            <div class="row g-2 mb-2">
                                <div class="col-6">
                                    <label class="form-label small fw-semibold">Amount ({{ $sym }})</label>
                                    <input type="number" step="0.01" min="0.01" max="{{ $settlement->remaining_amount }}" name="amount" value="{{ $settlement->remaining_amount }}" class="form-control form-control-sm fw-bold" required>
                                </div>
                                <div class="col-6">
                                    <label class="form-label small fw-semibold">Method</label>
                                    <select name="payment_method" class="form-select form-select-sm" required>
                                        @foreach (\App\Modules\Settlement\Models\MerchantSettlement::PAYMENT_METHODS as $key => $label)
                                            <option value="{{ $key }}" @selected($settlement->payment_method === $key)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                            <div class="mb-2">
                                <label class="form-label small fw-semibold">Transaction / Reference ID</label>
                                <input type="text" name="payment_reference" class="form-control form-control-sm" placeholder="Bank UTR / bKash TrxID" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label small fw-semibold">Payout Note</label>
                                <input type="text" name="notes" class="form-control form-control-sm" placeholder="Optional note">
                            </div>
                            <button type="submit" class="btn btn-sm btn-primary w-100">Record Payment</button>
                        </form>
                    </div>
                @endcan
            @endif

            @if (in_array($settlement->status, ['approved', 'partially_paid', 'completed'], true))
                @can('reverse', $settlement)
                    <div class="erp-card p-4 border-warning">
                        <h6 class="fw-bold text-warning-emphasis mb-2">Reverse Settlement</h6>
                        <p class="small text-muted mb-2">Creates compensating ledger credit without altering historical payout records.</p>
                        <form method="POST" action="{{ route('settlements.reverse', $settlement) }}" onsubmit="return confirm('Reverse this settlement and credit back balances to merchant wallet?')">
                            @csrf
                            <div class="mb-2">
                                <input type="text" name="reason" class="form-control form-control-sm" placeholder="Mandatory reversal justification" required>
                            </div>
                            <button type="submit" class="btn btn-sm btn-outline-warning w-100">Reverse Settlement</button>
                        </form>
                    </div>
                @endcan
            @endif
        </div>

        <div class="col-lg-7">
            <div class="erp-card overflow-hidden mb-4">
                <div class="p-3 border-bottom"><h6 class="fw-bold mb-0">Payment History ({{ $settlement->payments->count() }})</h6></div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0 small">
                        <thead class="table-light">
                            <tr>
                                <th>Payment #</th>
                                <th>Date</th>
                                <th>Method &amp; Ref</th>
                                <th>Paid By</th>
                                <th class="text-end">Amount</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($settlement->payments as $pay)
                                <tr>
                                    <td class="font-monospace fw-semibold">{{ $pay->payment_number }}</td>
                                    <td>{{ optional($pay->paid_at)->format('d M Y, h:i A') }}</td>
                                    <td>
                                        <span class="text-uppercase fw-semibold">{{ str_replace('_', ' ', $pay->payment_method) }}</span>
                                        <div class="text-muted font-monospace">{{ $pay->payment_reference }}</div>
                                    </td>
                                    <td>{{ $pay->payer?->name ?? '—' }}</td>
                                    <td class="text-end fw-semibold text-success">{{ $sym }} {{ number_format((float) $pay->amount, 2) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="text-center py-3 text-muted">No payouts recorded yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="erp-card overflow-hidden">
                <div class="p-3 border-bottom"><h6 class="fw-bold mb-0">Settled Parcels ({{ $settlement->items->count() }})</h6></div>
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle mb-0 small">
                        <thead class="table-light">
                            <tr>
                                <th>Tracking #</th>
                                <th class="text-end">COD Collected</th>
                                <th class="text-end">Delivery Fee</th>
                                <th class="text-end">COD Fee</th>
                                <th class="text-end">Net Amount</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($settlement->items as $item)
                                <tr>
                                    <td class="font-monospace fw-semibold">
                                        @if ($item->parcel)
                                            <a href="{{ route('parcels.show', $item->parcel) }}" class="text-decoration-none">{{ $item->parcel->tracking_number }}</a>
                                        @else
                                            #{{ $item->parcel_id }}
                                        @endif
                                    </td>
                                    <td class="text-end">{{ $sym }} {{ number_format((float) $item->cod_amount, 2) }}</td>
                                    <td class="text-end text-muted">{{ $sym }} {{ number_format((float) $item->delivery_charge, 2) }}</td>
                                    <td class="text-end text-muted">{{ $sym }} {{ number_format((float) $item->cod_charge, 2) }}</td>
                                    <td class="text-end fw-semibold">{{ $sym }} {{ number_format((float) $item->net_amount, 2) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endsection
