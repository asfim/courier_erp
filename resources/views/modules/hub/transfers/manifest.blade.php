<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Transfer Manifest — {{ $transfer->manifest->manifest_number }}</title>
    <link rel="stylesheet" href="{{ asset('assets/vendor/bootstrap/css/bootstrap.min.css') }}">
    <style>
        .qr-box svg { width: 76px; height: 76px; }
        @media print { .no-print { display: none !important; } }
    </style>
</head>
<body class="bg-light">
<div class="container py-4" style="max-width: 900px;">
    <div class="text-end mb-3 no-print">
        <button onclick="window.print()" class="btn btn-primary btn-sm">Print Manifest</button>
    </div>
    <div class="card p-4 border-0 shadow-sm">
        <div class="d-flex justify-content-between align-items-center border-bottom pb-3 mb-3">
            <div>
                <h4 class="fw-bold mb-0">{{ $transfer->company?->name }}</h4>
                <div class="small text-muted">TRANSFER MANIFEST &bull; {{ $transfer->transfer_number }}</div>
                <div class="small">From: <strong>{{ $transfer->fromHub?->name ?? $transfer->fromBranch?->name }}</strong> &rarr; To: <strong>{{ $transfer->toHub?->name ?? $transfer->toBranch?->name }}</strong></div>
            </div>
            <div class="d-flex align-items-center gap-3">
                <div class="text-end">
                    <div>{!! $barcodeSvg !!}</div>
                    <div class="fw-bold font-monospace small">{{ $transfer->manifest->manifest_number }}</div>
                </div>
                <div class="qr-box">{!! $qrSvg !!}</div>
            </div>
        </div>

        <div class="row g-2 small mb-3">
            <div class="col-3">Vehicle: <strong>{{ $transfer->manifest->vehicle_number ?? '—' }}</strong></div>
            <div class="col-3">Driver: <strong>{{ $transfer->manifest->driver_name ?? '—' }}</strong></div>
            <div class="col-3">Total Parcels: <strong>{{ $transfer->manifest->total_parcels }}</strong></div>
            <div class="col-3">Total Weight: <strong>{{ $transfer->manifest->total_weight_kg }} KG</strong></div>
        </div>

        <table class="table table-bordered table-sm small mb-4">
            <thead class="table-light"><tr><th>#</th><th>Tracking Number</th><th>Destination Branch</th><th>Weight (KG)</th><th>COD Amount</th><th>Check</th></tr></thead>
            <tbody>
            @foreach ($transfer->manifest->items as $idx => $item)
                <tr>
                    <td>{{ $idx + 1 }}</td>
                    <td class="font-monospace fw-bold">{{ $item->tracking_number }}</td>
                    <td>{{ $item->destination_branch_name }}</td>
                    <td>{{ $item->weight_kg }}</td>
                    <td>{{ number_format((float) $item->cod_amount, 2) }}</td>
                    <td style="width: 80px;">[ &nbsp;&nbsp; ]</td>
                </tr>
            @endforeach
            </tbody>
        </table>

        <div class="row pt-4 small text-muted text-center">
            <div class="col-4 border-top pt-2">Dispatched By ({{ $transfer->manifest->generator?->name }})</div>
            <div class="col-4 border-top pt-2">Driver Signature</div>
            <div class="col-4 border-top pt-2">Destination Receiving Officer</div>
        </div>
    </div>
</div>
</body>
</html>
