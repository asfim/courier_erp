@extends('layouts.app')

@section('title', 'Exchange '.$exchangeOrder->exchange_number)
@section('page_title', 'Exchange '.$exchangeOrder->exchange_number)
@section('page_subtitle', 'Original Parcel: '.($exchangeOrder->originalParcel?->tracking_number ?? 'N/A'))

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('returns.index') }}">Returns &amp; Exchanges</a></li>
    <li class="breadcrumb-item active">{{ $exchangeOrder->exchange_number }}</li>
@endsection

@section('page_actions')
    <a href="{{ route('returns.index') }}" class="btn btn-outline-secondary btn-sm">Back to List</a>
@endsection

@section('content')
    @php $sym = config('erp.currency_symbol', '৳'); @endphp

    <div class="row g-4">
        <div class="col-lg-6">
            <div class="erp-card p-4">
                <h6 class="fw-bold mb-3">Exchange Order Summary</h6>
                <dl class="row small mb-0">
                    <dt class="col-5 text-muted">Exchange Number</dt>
                    <dd class="col-7 font-monospace fw-semibold">{{ $exchangeOrder->exchange_number }}</dd>
                    <dt class="col-5 text-muted">Status</dt>
                    <dd class="col-7"><span class="badge text-bg-primary">{{ \App\Modules\ReturnExchange\Models\ExchangeOrder::STATUSES[$exchangeOrder->status] ?? $exchangeOrder->status }}</span></dd>
                    <dt class="col-5 text-muted">Original Parcel</dt>
                    <dd class="col-7">
                        @if ($exchangeOrder->originalParcel)
                            <a href="{{ route('parcels.show', $exchangeOrder->originalParcel) }}" class="font-monospace fw-semibold text-decoration-none">{{ $exchangeOrder->originalParcel->tracking_number }}</a>
                        @endif
                    </dd>
                    <dt class="col-5 text-muted">Replacement Parcel</dt>
                    <dd class="col-7">
                        @if ($exchangeOrder->replacementParcel)
                            <a href="{{ route('parcels.show', $exchangeOrder->replacementParcel) }}" class="font-monospace fw-semibold text-success text-decoration-none">{{ $exchangeOrder->replacementParcel->tracking_number }}</a>
                        @else
                            <span class="text-muted">Not generated yet</span>
                        @endif
                    </dd>
                    <dt class="col-5 text-muted">Linked Return</dt>
                    <dd class="col-7">
                        @if ($exchangeOrder->returnRequest)
                            <a href="{{ route('returns.show', $exchangeOrder->returnRequest) }}" class="font-monospace text-decoration-none">{{ $exchangeOrder->returnRequest->return_number }}</a>
                        @else
                            —
                        @endif
                    </dd>
                    <dt class="col-5 text-muted">Replacement Item</dt>
                    <dd class="col-7">{{ $exchangeOrder->replacement_description }} ({{ $exchangeOrder->replacement_weight_kg }} KG)</dd>
                    <dt class="col-5 text-muted">COD Difference</dt>
                    <dd class="col-7">{{ $sym }} {{ number_format((float) $exchangeOrder->cod_difference_amount, 2) }}</dd>
                    <dt class="col-5 text-muted">Exchange Fee</dt>
                    <dd class="col-7 mb-0">{{ $sym }} {{ number_format((float) $exchangeOrder->exchange_charge, 2) }}</dd>
                </dl>
            </div>
        </div>

        <div class="col-lg-6">
            @if ($exchangeOrder->status === 'requested')
                @can('approve', $exchangeOrder)
                    <div class="erp-card p-4 mb-3 border-success">
                        <h6 class="fw-bold text-success mb-2">Approve &amp; Book Replacement Parcel</h6>
                        <form method="POST" action="{{ route('returns.exchanges.approve', $exchangeOrder) }}">
                            @csrf
                            <div class="row g-2 mb-3">
                                <div class="col-6">
                                    <label class="form-label small fw-semibold">COD Difference ({{ $sym }})</label>
                                    <input type="number" step="0.01" min="0" name="cod_difference_amount" value="{{ $exchangeOrder->cod_difference_amount }}" class="form-control form-control-sm">
                                </div>
                                <div class="col-6">
                                    <label class="form-label small fw-semibold">Exchange Fee ({{ $sym }})</label>
                                    <input type="number" step="0.01" min="0" name="exchange_charge" value="{{ $exchangeOrder->exchange_charge }}" class="form-control form-control-sm">
                                </div>
                            </div>
                            <button type="submit" class="btn btn-sm btn-success w-100">Approve &amp; Generate Replacement Parcel</button>
                        </form>
                    </div>
                @endcan

                @can('reject', $exchangeOrder)
                    <div class="erp-card p-4 border-danger">
                        <h6 class="fw-bold text-danger mb-2">Reject Exchange Order</h6>
                        <form method="POST" action="{{ route('returns.exchanges.reject', $exchangeOrder) }}">
                            @csrf
                            <div class="mb-2"><input type="text" name="reason" class="form-control form-control-sm" placeholder="Rejection reason" required></div>
                            <button type="submit" class="btn btn-sm btn-outline-danger w-100">Reject Exchange</button>
                        </form>
                    </div>
                @endcan
            @endif

            @if ($exchangeOrder->status === 'replacement_booked')
                @can('complete', $exchangeOrder)
                    <div class="erp-card p-4 border-primary">
                        <h6 class="fw-bold text-primary mb-2">Finalize Exchange Order</h6>
                        <form method="POST" action="{{ route('returns.exchanges.complete', $exchangeOrder) }}">
                            @csrf
                            <button type="submit" class="btn btn-sm btn-primary w-100">Mark Exchange Completed</button>
                        </form>
                    </div>
                @endcan
            @endif
        </div>
    </div>
@endsection
