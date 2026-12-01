@extends('layouts.app')

@section('title', $merchant->business_name)
@section('page_title', $merchant->business_name)
@section('page_subtitle', $merchant->merchant_code.' • Owner: '.$merchant->owner_name.' • '.$merchant->phone)

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('merchants.index') }}">Merchants</a></li>
    <li class="breadcrumb-item active">{{ $merchant->merchant_code }}</li>
@endsection

@section('page_actions')
    @can('viewWallet', [\App\Modules\Settlement\Models\MerchantSettlement::class, $merchant])
        <a href="{{ route('settlements.wallet', $merchant) }}" class="btn btn-sm btn-outline-primary">Wallet &amp; Ledger</a>
    @endcan
    @can('update', $merchant)
        <a href="{{ route('merchants.edit', $merchant) }}" class="btn btn-sm btn-primary">Edit Merchant</a>
    @endcan
    @if ($merchant->status === 'pending')
        @can('approve', $merchant)
            <form action="{{ route('merchants.approve', $merchant) }}" method="POST" class="d-inline">
                @csrf
                <button type="submit" class="btn btn-sm btn-success">Approve Merchant</button>
            </form>
        @endcan
    @endif
@endsection

@section('content')
    <div class="row g-3 mb-4">
        <div class="col-6 col-md-3"><div class="kpi-card"><div class="kpi-label">Total Parcels</div><div class="kpi-value mt-1">{{ $stats['total'] }}</div></div></div>
        <div class="col-6 col-md-3"><div class="kpi-card"><div class="kpi-label">Delivered</div><div class="kpi-value mt-1 text-success">{{ $stats['delivered'] }}</div></div></div>
        <div class="col-6 col-md-3"><div class="kpi-card"><div class="kpi-label">Returned</div><div class="kpi-value mt-1 text-danger">{{ $stats['returned'] }}</div></div></div>
        <div class="col-6 col-md-3"><div class="kpi-card"><div class="kpi-label">COD Volume</div><div class="kpi-value mt-1">{{ config('erp.currency_symbol') }} {{ number_format((float) $stats['cod_volume'], 2) }}</div></div></div>
    </div>

    <div class="row g-4">
        <div class="col-lg-5">
            <div class="erp-card p-4 mb-4">
                <h6 class="fw-bold mb-3">Merchant Profile</h6>
                <dl class="row small mb-0">
                    <dt class="col-5 text-muted">Status</dt>
                    <dd class="col-7"><span class="badge {{ $merchant->status === 'active' ? 'text-bg-success' : 'text-bg-warning' }}">{{ ucfirst($merchant->status) }}</span></dd>
                    <dt class="col-5 text-muted">Branch</dt>
                    <dd class="col-7">{{ $merchant->assignedBranch?->name ?? 'Unassigned' }}</dd>
                    <dt class="col-5 text-muted">Settlement Cycle</dt>
                    <dd class="col-7 text-capitalize">{{ $merchant->settlement_cycle }}</dd>
                    <dt class="col-5 text-muted">COD Fee Rate</dt>
                    <dd class="col-7">{{ $merchant->cod_charge_percent }}%</dd>
                    <dt class="col-5 text-muted">Mobile Banking</dt>
                    <dd class="col-7 text-uppercase">{{ $merchant->mobile_banking_provider }} {{ $merchant->mobile_banking_number }}</dd>
                    <dt class="col-5 text-muted">Address</dt>
                    <dd class="col-7 mb-0">{{ $merchant->address }}</dd>
                </dl>
            </div>

            <div class="erp-card p-4">
                <h6 class="fw-bold mb-3">Pickup Locations ({{ $merchant->addresses->count() }})</h6>
                @foreach ($merchant->addresses as $addr)
                    <div class="border rounded p-2 mb-2 small">
                        <div class="fw-semibold">{{ $addr->label }} @if($addr->is_default)<span class="badge text-bg-primary">Default</span>@endif</div>
                        <div>{{ $addr->contact_name }} &bull; {{ $addr->phone }}</div>
                        <div class="text-muted">{{ $addr->address }}</div>
                    </div>
                @endforeach

                @can('update', $merchant)
                    <hr>
                    <form action="{{ route('merchants.addresses.store', $merchant) }}" method="POST" class="row g-2">
                        @csrf
                        <div class="col-6"><input type="text" name="label" class="form-control form-control-sm" placeholder="Label (Warehouse 2)" required></div>
                        <div class="col-6"><input type="text" name="contact_name" class="form-control form-control-sm" placeholder="Contact Person" required></div>
                        <div class="col-6"><input type="text" name="phone" class="form-control form-control-sm" placeholder="Phone" required></div>
                        <div class="col-6 d-flex align-items-center"><div class="form-check"><input type="checkbox" name="is_default" value="1" class="form-check-input" id="mdef"><label for="mdef" class="form-check-label small">Default</label></div></div>
                        <div class="col-12"><input type="text" name="address" class="form-control form-control-sm" placeholder="Full Pickup Address" required></div>
                        <div class="col-12"><button type="submit" class="btn btn-sm btn-outline-primary">Add Pickup Address</button></div>
                    </form>
                @endcan
            </div>
        </div>

        <div class="col-lg-7">
            <div class="erp-card overflow-hidden">
                <div class="p-3 border-bottom"><h6 class="fw-bold mb-0">Recent Parcels</h6></div>
                <div class="table-responsive">
                    <table class="table table-hover table-sm mb-0">
                        <thead><tr><th>Tracking #</th><th>Receiver</th><th>COD</th><th>Charge</th><th>Status</th></tr></thead>
                        <tbody>
                        @forelse ($parcels as $parcel)
                            <tr>
                                <td><a href="{{ route('parcels.show', $parcel) }}" class="fw-semibold font-monospace text-decoration-none">{{ $parcel->tracking_number }}</a></td>
                                <td class="small">{{ $parcel->receiver_name }}<br><span class="text-muted">{{ $parcel->receiver_phone }}</span></td>
                                <td class="small">{{ config('erp.currency_symbol') }} {{ number_format((float) $parcel->cod_amount, 2) }}</td>
                                <td class="small">{{ config('erp.currency_symbol') }} {{ number_format((float) ($parcel->charge?->total_charge ?? 0), 2) }}</td>
                                <td><span class="badge text-bg-light border text-dark">{{ $parcel->current_status }}</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center text-muted py-3">No parcels booked by this merchant yet.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="p-3 border-top">{{ $parcels->links() }}</div>
            </div>
        </div>
    </div>
@endsection
