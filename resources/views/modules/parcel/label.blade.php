<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Shipping Label — {{ $parcel->tracking_number }}</title>
    <link rel="stylesheet" href="{{ asset('assets/vendor/bootstrap/css/bootstrap.min.css') }}">
    <style>
        body { background: #f8fafc; font-family: system-ui, sans-serif; }
        .label-sheet {
            background: #fff;
            border: 2px solid #0f172a;
            margin: 1.5rem auto;
            padding: 1rem;
            width: {{ $format === 'a4' ? '720px' : '420px' }};
        }
        .qr-box svg { width: 78px; height: 78px; }
        .barcode-box svg { max-width: 100%; height: auto; }
        @media print {
            body { background: #fff; }
            .no-print { display: none !important; }
            .label-sheet { margin: 0; border-width: 1px; }
        }
    </style>
</head>
<body>
<div class="text-center mt-3 no-print">
    <button onclick="window.print()" class="btn btn-primary btn-sm">Print {{ strtoupper($format) }} Label</button>
</div>
<div class="label-sheet">
    <div class="d-flex justify-content-between align-items-center border-bottom pb-2 mb-2">
        <div>
            <div class="fw-bold">{{ $parcel->company?->name }}</div>
            <div class="small text-muted">{{ strtoupper($parcel->booking_type) }} &bull; {{ strtoupper($parcel->payment_type) }}</div>
        </div>
        <div class="text-end">
            <span class="badge text-bg-dark fs-6">{{ $parcel->destinationBranch?->code ?? $parcel->originBranch?->code }}</span>
        </div>
    </div>

    <div class="d-flex align-items-center justify-content-between gap-2 my-2">
        <div class="text-center flex-grow-1">
            <div class="barcode-box mb-1">{!! $barcodeSvg !!}</div>
            <div class="fw-bold font-monospace">{{ $parcel->tracking_number }}</div>
        </div>
        <div class="qr-box flex-shrink-0">{!! $qrSvg !!}</div>
    </div>

    <div class="row g-2 border-top border-bottom py-2 small">
        <div class="col-6 border-end">
            <div class="text-uppercase text-muted fw-bold" style="font-size: 0.7rem;">From (Sender)</div>
            <div class="fw-semibold">{{ $parcel->sender_name }}</div>
            <div>{{ $parcel->sender_phone }}</div>
            <div class="text-muted">{{ $parcel->sender_address }}</div>
        </div>
        <div class="col-6">
            <div class="text-uppercase text-muted fw-bold" style="font-size: 0.7rem;">To (Receiver)</div>
            <div class="fw-semibold">{{ $parcel->receiver_name }}</div>
            <div>{{ $parcel->receiver_phone }}</div>
            <div>{{ $parcel->receiver_address }}</div>
            @if ($parcel->receiverArea || $parcel->receiverDistrict)
                <div class="fw-semibold mt-1">{{ $parcel->receiverArea?->name }} {{ $parcel->receiverDistrict?->name }}</div>
            @endif
        </div>
    </div>

    <div class="d-flex justify-content-between align-items-center pt-2 small">
        <div>Weight: <strong>{{ $parcel->weight_kg }} KG</strong> &bull; Qty: <strong>{{ $parcel->quantity }}</strong></div>
        <div class="fw-bold fs-6">
            COD: {{ config('erp.currency_symbol') }} {{ number_format((float) $parcel->cod_amount, 2) }}
        </div>
    </div>
</div>
</body>
</html>
