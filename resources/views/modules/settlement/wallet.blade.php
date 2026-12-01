@extends('layouts.app')

@section('title', 'Wallet & Ledger — '.$merchant->business_name)
@section('page_title', $merchant->business_name.' — Wallet & Ledger')
@section('page_subtitle', $merchant->merchant_code.' • Settlement Cycle: '.ucfirst($merchant->settlement_cycle))

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('settlements.index') }}">Settlements</a></li>
    <li class="breadcrumb-item active">Wallet &amp; Ledger</li>
@endsection

@section('page_actions')
    <a href="{{ route('settlements.index') }}" class="btn btn-outline-secondary btn-sm">All Settlements</a>
    @can('create', \App\Modules\Settlement\Models\MerchantSettlement::class)
        <a href="{{ route('settlements.create', ['merchant_id' => $merchant->id]) }}" class="btn btn-primary btn-sm">
            <i class="bi bi-cash-coin me-1"></i>Generate Settlement
        </a>
    @endcan
@endsection

@section('content')
    @php $sym = config('erp.currency_symbol', '৳'); @endphp

    <div class="row g-3 mb-4">
        <div class="col-6 col-md"><div class="kpi-card"><div class="kpi-label">Available Balance</div><div class="kpi-value mt-1 text-success">{{ $sym }} {{ number_format((float) $wallet->available_balance, 2) }}</div></div></div>
        <div class="col-6 col-md"><div class="kpi-card"><div class="kpi-label">Pending Settlement</div><div class="kpi-value mt-1 text-warning">{{ $sym }} {{ number_format((float) $wallet->pending_settlement_balance, 2) }}</div></div></div>
        <div class="col-6 col-md"><div class="kpi-card"><div class="kpi-label">Total COD Credited</div><div class="kpi-value mt-1">{{ $sym }} {{ number_format((float) $wallet->total_cod_credited, 2) }}</div></div></div>
        <div class="col-6 col-md"><div class="kpi-card"><div class="kpi-label">Total Charges Debited</div><div class="kpi-value mt-1 text-danger">{{ $sym }} {{ number_format((float) $wallet->total_charges_debited, 2) }}</div></div></div>
        <div class="col-12 col-md"><div class="kpi-card"><div class="kpi-label">Total Settled</div><div class="kpi-value mt-1 text-primary">{{ $sym }} {{ number_format((float) $wallet->total_settled, 2) }}</div></div></div>
    </div>

    <div class="alert alert-light border d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4 small">
        <div>
            <i class="bi bi-box-seam me-2 text-primary"></i>
            <strong>{{ $eligibleParcels->count() }}</strong> delivered parcel(s) are currently eligible for a new settlement batch.
        </div>
        @can('create', \App\Modules\Settlement\Models\MerchantSettlement::class)
            @if ($eligibleParcels->isNotEmpty())
                <a href="{{ route('settlements.create', ['merchant_id' => $merchant->id]) }}" class="btn btn-sm btn-primary">
                    Settle Eligible Parcels
                </a>
            @endif
        @endcan
    </div>

    <div class="row g-4">
        <div class="col-lg-8">
            <div class="erp-card overflow-hidden">
                <div class="p-3 border-bottom d-flex justify-content-between align-items-center">
                    <h6 class="fw-bold mb-0"><i class="bi bi-journal-check me-2 text-primary"></i>Immutable Wallet Ledger</h6>
                    <span class="badge text-bg-light border text-muted">Append-Only Ledger</span>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle mb-0 small">
                        <thead class="table-light">
                            <tr>
                                <th>Tx #</th>
                                <th>Date</th>
                                <th>Type &amp; Reference</th>
                                <th>Direction</th>
                                <th class="text-end">Amount</th>
                                <th class="text-end">Balance After</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($transactions as $tx)
                                <tr>
                                    <td class="font-monospace fw-semibold">{{ $tx->transaction_number }}</td>
                                    <td>{{ optional($tx->created_at)->format('d M Y, h:i A') }}</td>
                                    <td>
                                        <div class="fw-semibold text-capitalize">{{ str_replace('_', ' ', $tx->transaction_type) }}</div>
                                        <div class="text-muted">{{ $tx->description }}</div>
                                    </td>
                                    <td>
                                        <span class="badge {{ $tx->direction === 'credit' ? 'text-bg-success' : 'text-bg-danger' }}">
                                            {{ strtoupper($tx->direction) }}
                                        </span>
                                    </td>
                                    <td class="text-end fw-semibold {{ $tx->direction === 'credit' ? 'text-success' : 'text-danger' }}">
                                        {{ $tx->direction === 'credit' ? '+' : '-' }}{{ $sym }} {{ number_format((float) $tx->amount, 2) }}
                                    </td>
                                    <td class="text-end font-monospace">{{ $sym }} {{ number_format((float) $tx->balance_after, 2) }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="text-center py-4 text-muted">No wallet ledger entries posted yet.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($transactions->hasPages())
                    <div class="p-3 border-top">{{ $transactions->links() }}</div>
                @endif
            </div>
        </div>

        <div class="col-lg-4">
            <div class="erp-card p-4">
                <h6 class="fw-bold mb-3">Recent Settlements</h6>
                @forelse ($recentSettlements as $stl)
                    <div class="border rounded p-2 mb-2 small d-flex justify-content-between align-items-center">
                        <div>
                            <a href="{{ route('settlements.show', $stl) }}" class="font-monospace fw-semibold text-decoration-none">{{ $stl->settlement_number }}</a>
                            <div class="text-muted">{{ $stl->created_at->format('d M Y') }} &bull; {{ ucfirst(str_replace('_', ' ', $stl->status)) }}</div>
                        </div>
                        <div class="text-end fw-semibold">{{ $sym }} {{ number_format((float) $stl->net_payable, 2) }}</div>
                    </div>
                @empty
                    <p class="text-muted small mb-0">No settlement batches yet.</p>
                @endforelse
            </div>
        </div>
    </div>
@endsection
