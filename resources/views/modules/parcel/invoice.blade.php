<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Booking Invoice — {{ $parcel->tracking_number }}</title>
    <link rel="stylesheet" href="{{ asset('assets/vendor/bootstrap/css/bootstrap.min.css') }}">
    <style>
        @media print { .no-print { display: none !important; } }
    </style>
</head>
<body class="bg-light">
<div class="container py-4" style="max-width: 800px;">
    <div class="text-end mb-3 no-print">
        <button onclick="window.print()" class="btn btn-primary btn-sm">Print Invoice</button>
    </div>
    <div class="card p-4 shadow-sm border-0">
        <div class="d-flex justify-content-between border-bottom pb-3 mb-3">
            <div>
                <h4 class="fw-bold mb-0">{{ $parcel->company?->name }}</h4>
                <div class="small text-muted">{{ $parcel->company?->address }}</div>
                <div class="small text-muted">{{ $parcel->company?->phone }} &bull; {{ $parcel->company?->email }}</div>
            </div>
            <div class="text-end">
                <div class="fw-bold text-primary">BOOKING INVOICE</div>
                <div class="font-monospace fw-bold">{{ $parcel->tracking_number }}</div>
                <div class="small text-muted">Date: {{ $parcel->created_at?->format('d M Y, h:i A') }}</div>
            </div>
        </div>

        <div class="row g-3 mb-4 small">
            <div class="col-6">
                <div class="fw-bold text-uppercase text-muted">Sender</div>
                <div class="fw-semibold">{{ $parcel->sender_name }}</div>
                <div>{{ $parcel->sender_phone }}</div>
                <div>{{ $parcel->sender_address }}</div>
            </div>
            <div class="col-6">
                <div class="fw-bold text-uppercase text-muted">Receiver</div>
                <div class="fw-semibold">{{ $parcel->receiver_name }}</div>
                <div>{{ $parcel->receiver_phone }}</div>
                <div>{{ $parcel->receiver_address }}</div>
            </div>
        </div>

        <table class="table table-bordered table-sm small mb-4">
            <thead class="table-light"><tr><th>Description</th><th>Category</th><th>Qty</th><th>Weight</th><th>COD Amount</th><th>Delivery Fee</th></tr></thead>
            <tbody>
            <tr>
                <td>{{ $parcel->product_description }}</td>
                <td class="text-capitalize">{{ $parcel->parcel_category }}</td>
                <td>{{ $parcel->quantity }}</td>
                <td>{{ $parcel->weight_kg }} KG</td>
                <td>{{ config('erp.currency_symbol') }} {{ number_format((float) $parcel->cod_amount, 2) }}</td>
                <td class="fw-bold">{{ config('erp.currency_symbol') }} {{ number_format((float) ($parcel->charge?->total_charge ?? 0), 2) }}</td>
            </tr>
            </tbody>
        </table>

        <div class="small text-muted border-top pt-2">
            Origin: {{ $parcel->originBranch?->name }} &rarr; Destination: {{ $parcel->destinationBranch?->name }} &bull; Status: {{ $parcel->current_status }}
        </div>
    </div>
</div>
</body>
</html>
