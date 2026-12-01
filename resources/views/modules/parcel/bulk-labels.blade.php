<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Bulk Parcel Labels</title>
    <link rel="stylesheet" href="{{ asset('assets/vendor/bootstrap/css/bootstrap.min.css') }}">
    <style>
        body { background: #f8fafc; font-family: system-ui, sans-serif; }
        .bulk-grid { display: grid; grid-template-columns: {{ $format === 'a4' ? '1fr 1fr' : '1fr' }}; gap: 1rem; max-width: 900px; margin: 1rem auto; }
        .label-card { background: #fff; border: 1.5px solid #0f172a; padding: 0.85rem; break-inside: avoid; }
        .qr-box svg { width: 64px; height: 64px; }
        @media print {
            body { background: #fff; }
            .no-print { display: none !important; }
        }
    </style>
</head>
<body>
<div class="text-center my-3 no-print">
    <button onclick="window.print()" class="btn btn-primary btn-sm">Print All ({{ $parcels->count() }}) Labels</button>
</div>
<div class="bulk-grid">
    @foreach ($parcels as $parcel)
        <div class="label-card">
            <div class="d-flex justify-content-between border-bottom pb-1 mb-2 small">
                <strong>{{ $parcel->company?->code }} &bull; {{ strtoupper($parcel->booking_type) }}</strong>
                <span class="badge text-bg-dark">{{ $parcel->destinationBranch?->code ?? $parcel->originBranch?->code }}</span>
            </div>
            <div class="d-flex justify-content-between align-items-center mb-2">
                <div>
                    <div>{!! $parcel->barcode_svg !!}</div>
                    <div class="fw-bold font-monospace small">{{ $parcel->tracking_number }}</div>
                </div>
                <div class="qr-box">{!! $parcel->qr_svg !!}</div>
            </div>
            <div class="small border-top pt-1">
                <div><strong>To:</strong> {{ $parcel->receiver_name }} ({{ $parcel->receiver_phone }})</div>
                <div class="text-muted">{{ $parcel->receiver_address }}</div>
                <div class="d-flex justify-content-between mt-1 fw-semibold">
                    <span>{{ $parcel->weight_kg }} KG</span>
                    <span>COD: {{ config('erp.currency_symbol') }} {{ number_format((float) $parcel->cod_amount, 2) }}</span>
                </div>
            </div>
        </div>
    @endforeach
</div>
</body>
</html>
