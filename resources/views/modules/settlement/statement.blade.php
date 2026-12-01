@extends('layouts.app')

@section('title', 'Statement — '.$settlement->settlement_number)
@section('page_title', 'Settlement Statement: '.$settlement->settlement_number)

@section('page_actions')
    <button type="button" onclick="window.print()" class="btn btn-sm btn-primary d-print-none">
        <i class="bi bi-printer me-1"></i>Print Statement
    </button>
@endsection

@section('content')
    @php $sym = config('erp.currency_symbol', '৳'); @endphp

    <div class="erp-card p-4">
        <div class="row border-bottom pb-3 mb-4 align-items-center">
            <div class="col-md-6">
                <h4 class="fw-bold mb-1">{{ $settlement->company?->name ?? config('app.name') }}</h4>
                <div class="small text-muted">{{ $settlement->company?->address }} &bull; {{ $settlement->company?->phone }}</div>
            </div>
            <div class="col-md-6 text-md-end">
                <div class="fw-bold fs-5 font-monospace">{{ $settlement->settlement_number }}</div>
                <div class="small text-muted">Generated: {{ $settlement->created_at->format('d M Y, h:i A') }}</div>
                <span class="badge text-bg-secondary mt-1">{{ strtoupper(str_replace('_', ' ', $settlement->status)) }}</span>
            </div>
        </div>

        <div class="row g-3 mb-4 small">
            <div class="col-md-6">
                <h6 class="fw-bold text-muted text-uppercase mb-2">Merchant Details</h6>
                <div class="fw-semibold">{{ $settlement->merchant?->business_name }} ({{ $settlement->merchant?->merchant_code }})</div>
                <div>{{ $settlement->merchant?->owner_name }} &bull; {{ $settlement->merchant?->phone }}</div>
                <div class="text-muted">{{ $settlement->merchant?->address }}</div>
            </div>
            <div class="col-md-6 text-md-end">
                <h6 class="fw-bold text-muted text-uppercase mb-2">Financial Summary</h6>
                <div>Gross COD: <strong>{{ $sym }} {{ number_format((float) $settlement->total_cod, 2) }}</strong></div>
                <div>Delivery + COD Fees: <strong>-{{ $sym }} {{ number_format((float) $settlement->delivery_charges + (float) $settlement->cod_charges, 2) }}</strong></div>
                <div>Adjustments: <strong>{{ $sym }} {{ number_format((float) $settlement->adjustments, 2) }}</strong></div>
                <div class="fs-6 mt-1">Net Payable: <strong>{{ $sym }} {{ number_format((float) $settlement->net_payable, 2) }}</strong></div>
                <div class="text-success">Paid: <strong>{{ $sym }} {{ number_format((float) $settlement->paid_amount, 2) }}</strong> &bull; Due: <strong>{{ $sym }} {{ number_format((float) $settlement->remaining_amount, 2) }}</strong></div>
            </div>
        </div>

        <h6 class="fw-bold mb-2">Parcel Line Items</h6>
        <table class="table table-sm table-bordered small mb-4">
            <thead class="table-light">
                <tr>
                    <th>#</th>
                    <th>Tracking #</th>
                    <th class="text-end">COD Collected</th>
                    <th class="text-end">Delivery Charge</th>
                    <th class="text-end">COD Charge</th>
                    <th class="text-end">Net</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($settlement->items as $idx => $item)
                    <tr>
                        <td>{{ $idx + 1 }}</td>
                        <td class="font-monospace">{{ $item->parcel?->tracking_number ?? '#'.$item->parcel_id }}</td>
                        <td class="text-end">{{ $sym }} {{ number_format((float) $item->cod_amount, 2) }}</td>
                        <td class="text-end">{{ $sym }} {{ number_format((float) $item->delivery_charge, 2) }}</td>
                        <td class="text-end">{{ $sym }} {{ number_format((float) $item->cod_charge, 2) }}</td>
                        <td class="text-end fw-semibold">{{ $sym }} {{ number_format((float) $item->net_amount, 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        @if ($settlement->payments->isNotEmpty())
            <h6 class="fw-bold mb-2">Disbursement Receipts</h6>
            <table class="table table-sm table-bordered small mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Receipt #</th>
                        <th>Method</th>
                        <th>Reference</th>
                        <th>Paid At</th>
                        <th>Authorized By</th>
                        <th class="text-end">Amount</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($settlement->payments as $pay)
                        <tr>
                            <td class="font-monospace">{{ $pay->payment_number }}</td>
                            <td class="text-uppercase">{{ str_replace('_', ' ', $pay->payment_method) }}</td>
                            <td class="font-monospace">{{ $pay->payment_reference }}</td>
                            <td>{{ optional($pay->paid_at)->format('d M Y, h:i A') }}</td>
                            <td>{{ $pay->payer?->name ?? '—' }}</td>
                            <td class="text-end fw-semibold">{{ $sym }} {{ number_format((float) $pay->amount, 2) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
@endsection
