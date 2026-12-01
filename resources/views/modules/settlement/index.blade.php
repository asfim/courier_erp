@extends('layouts.app')

@section('title', 'Merchant Settlements')
@section('page_title', auth()->user()->hasRole('Merchant') ? 'My Wallet & Settlements' : 'Merchant Wallets & Settlements')
@section('page_subtitle', 'Manage merchant wallet balances, immutable ledgers, settlement batches, approvals, and payouts.')

@section('breadcrumbs')
    <li class="breadcrumb-item active">Settlements</li>
@endsection

@section('page_actions')
    @if ($myWallet)
        <a href="{{ route('settlements.my-wallet') }}" class="btn btn-outline-primary btn-sm">
            <i class="bi bi-journal-text me-1"></i>View Full Ledger
        </a>
    @endif
    @can('create', \App\Modules\Settlement\Models\MerchantSettlement::class)
        <a href="{{ route('settlements.create') }}" class="btn btn-primary btn-sm">
            <i class="bi bi-plus-lg me-1"></i>Generate Settlement
        </a>
    @endcan
@endsection

@section('content')
    @php $sym = config('erp.currency_symbol', '৳'); @endphp

    @if ($myWallet)
        <div class="row g-3 mb-4">
            <div class="col-6 col-md"><div class="kpi-card"><div class="kpi-label">Available Balance</div><div class="kpi-value mt-1 text-success">{{ $sym }} {{ number_format((float) $myWallet->available_balance, 2) }}</div></div></div>
            <div class="col-6 col-md"><div class="kpi-card"><div class="kpi-label">Pending Settlement</div><div class="kpi-value mt-1 text-warning">{{ $sym }} {{ number_format((float) $myWallet->pending_settlement_balance, 2) }}</div></div></div>
            <div class="col-6 col-md"><div class="kpi-card"><div class="kpi-label">Total COD Credited</div><div class="kpi-value mt-1">{{ $sym }} {{ number_format((float) $myWallet->total_cod_credited, 2) }}</div></div></div>
            <div class="col-6 col-md"><div class="kpi-card"><div class="kpi-label">Charges Deducted</div><div class="kpi-value mt-1 text-muted">{{ $sym }} {{ number_format((float) $myWallet->total_charges_debited, 2) }}</div></div></div>
            <div class="col-12 col-md"><div class="kpi-card"><div class="kpi-label">Total Settled</div><div class="kpi-value mt-1 text-primary">{{ $sym }} {{ number_format((float) $myWallet->total_settled, 2) }}</div></div></div>
        </div>
    @elseif ($merchantsWithWallets->isNotEmpty())
        <div class="erp-card overflow-hidden mb-4">
            <div class="p-3 border-bottom d-flex justify-content-between align-items-center">
                <h6 class="fw-bold mb-0"><i class="bi bi-wallet2 me-2 text-primary"></i>Merchant Wallets Summary</h6>
            </div>
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0 small">
                    <thead class="table-light">
                        <tr>
                            <th>Merchant</th>
                            <th>Cycle</th>
                            <th class="text-end">Available</th>
                            <th class="text-end">Pending</th>
                            <th class="text-end">Total Settled</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($merchantsWithWallets as $m)
                            <tr>
                                <td>
                                    <div class="fw-semibold">{{ $m->business_name }}</div>
                                    <div class="text-muted">{{ $m->merchant_code }} &bull; {{ $m->assignedBranch?->name ?? 'Unassigned' }}</div>
                                </td>
                                <td class="text-capitalize">{{ $m->settlement_cycle }}</td>
                                <td class="text-end fw-semibold text-success">{{ $sym }} {{ number_format((float) ($m->wallet?->available_balance ?? 0), 2) }}</td>
                                <td class="text-end text-warning">{{ $sym }} {{ number_format((float) ($m->wallet?->pending_settlement_balance ?? 0), 2) }}</td>
                                <td class="text-end">{{ $sym }} {{ number_format((float) ($m->wallet?->total_settled ?? 0), 2) }}</td>
                                <td class="text-end">
                                    <a href="{{ route('settlements.wallet', $m) }}" class="btn btn-sm btn-outline-secondary">Wallet &amp; Ledger</a>
                                    @can('create', \App\Modules\Settlement\Models\MerchantSettlement::class)
                                        <a href="{{ route('settlements.create', ['merchant_id' => $m->id]) }}" class="btn btn-sm btn-outline-primary">Settle</a>
                                    @endcan
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    <div class="erp-card p-3 mb-3">
        <form method="GET" action="{{ route('settlements.index') }}" class="row g-2 align-items-end">
            <div class="col-md-4">
                <label class="form-label small fw-semibold mb-1">Search</label>
                <input type="text" name="search" value="{{ $search }}" class="form-control form-control-sm" placeholder="Settlement #">
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold mb-1">Status</label>
                <select name="status" class="form-select form-select-sm">
                    <option value="">All Statuses</option>
                    @foreach (\App\Modules\Settlement\Models\MerchantSettlement::STATUSES as $key => $label)
                        <option value="{{ $key }}" @selected($status === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-sm btn-primary">Filter</button>
                <a href="{{ route('settlements.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>

    <div class="erp-card overflow-hidden">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 small">
                <thead class="table-light">
                    <tr>
                        <th>Settlement #</th>
                        <th>Merchant</th>
                        <th>Parcels</th>
                        <th class="text-end">Gross COD</th>
                        <th class="text-end">Charges</th>
                        <th class="text-end">Net Payable</th>
                        <th class="text-end">Paid</th>
                        <th class="text-end">Remaining</th>
                        <th>Status</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($settlements as $stl)
                        <tr>
                            <td class="font-monospace fw-semibold">
                                <a href="{{ route('settlements.show', $stl) }}" class="text-decoration-none">{{ $stl->settlement_number }}</a>
                                <div class="text-muted fw-normal">{{ $stl->created_at->format('d M Y') }}</div>
                            </td>
                            <td>
                                <div class="fw-semibold">{{ $stl->merchant?->business_name }}</div>
                                <div class="text-muted">{{ ucfirst(str_replace('_', ' ', $stl->payment_method)) }}</div>
                            </td>
                            <td>{{ $stl->items_count }}</td>
                            <td class="text-end">{{ $sym }} {{ number_format((float) $stl->total_cod, 2) }}</td>
                            <td class="text-end text-muted">{{ $sym }} {{ number_format((float) $stl->delivery_charges + (float) $stl->cod_charges, 2) }}</td>
                            <td class="text-end fw-semibold">{{ $sym }} {{ number_format((float) $stl->net_payable, 2) }}</td>
                            <td class="text-end text-success">{{ $sym }} {{ number_format((float) $stl->paid_amount, 2) }}</td>
                            <td class="text-end text-danger">{{ $sym }} {{ number_format((float) $stl->remaining_amount, 2) }}</td>
                            <td>
                                @php
                                    $cls = match ($stl->status) {
                                        'completed' => 'text-bg-success',
                                        'approved' => 'text-bg-primary',
                                        'partially_paid' => 'text-bg-info',
                                        'rejected', 'reversed' => 'text-bg-danger',
                                        default => 'text-bg-warning',
                                    };
                                @endphp
                                <span class="badge {{ $cls }}">{{ \App\Modules\Settlement\Models\MerchantSettlement::STATUSES[$stl->status] ?? ucfirst($stl->status) }}</span>
                            </td>
                            <td class="text-end">
                                <a href="{{ route('settlements.show', $stl) }}" class="btn btn-sm btn-outline-primary">Details</a>
                                @can('print', $stl)
                                    <a href="{{ route('settlements.statement', $stl) }}" class="btn btn-sm btn-outline-secondary" target="_blank">Print</a>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="text-center py-4 text-muted">No settlements recorded yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($settlements->hasPages())
            <div class="p-3 border-top">{{ $settlements->links() }}</div>
        @endif
    </div>
@endsection
