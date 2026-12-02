<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $report['meta']['title'] }} — Print View</title>
    <link rel="stylesheet" href="{{ asset('assets/vendor/bootstrap/css/bootstrap.min.css') }}">
    <style>
        @media print { .no-print { display: none !important; } body { font-size: 11px; } }
    </style>
</head>
<body class="bg-white p-4">
    <div class="d-flex justify-content-between align-items-start border-bottom pb-3 mb-3">
        <div>
            <h4 class="fw-bold mb-1">{{ config('app.name') }} — {{ $report['meta']['title'] }}</h4>
            <div class="small text-muted">
                Category: {{ $report['meta']['category'] }} &bull;
                Period: {{ $filters['from_date'] }} to {{ $filters['to_date'] }} &bull;
                Generated: {{ now()->format('d M Y, h:i A') }}
            </div>
        </div>
        <div class="no-print d-flex gap-2">
            <button onclick="window.print()" class="btn btn-sm btn-primary">Print / Save PDF</button>
            <a href="{{ route('reports.show', $report['meta']['key']) }}" class="btn btn-sm btn-outline-secondary">Back</a>
        </div>
    </div>

    @if (! empty($report['totals']))
        <div class="d-flex flex-wrap gap-3 mb-3 small">
            @foreach ($report['totals'] as $lbl => $val)
                <div class="border rounded px-3 py-2 bg-light">
                    <span class="text-muted">{{ $lbl }}:</span>
                    <strong class="ms-1">{{ $val }}</strong>
                </div>
            @endforeach
        </div>
    @endif

    <table class="table table-bordered table-sm align-middle small">
        <thead class="table-light">
            <tr>
                @foreach ($report['columns'] as $col)
                    <th>{{ $col }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($report['rows'] as $row)
                <tr>
                    @foreach ($row as $cell)
                        <td>{{ $cell }}</td>
                    @endforeach
                </tr>
            @empty
                <tr><td colspan="{{ max(1, count($report['columns'])) }}" class="text-center text-muted py-3">No records found.</td></tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
