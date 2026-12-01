<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Track Parcel — {{ config('app.name') }}</title>
    <link rel="stylesheet" href="{{ asset('assets/vendor/bootstrap/css/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/vendor/bootstrap-icons/font/bootstrap-icons.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/erp.css') }}">
</head>
<body class="bg-light">
<nav class="navbar bg-white border-bottom py-3">
    <div class="container">
        <a href="{{ route('public.track') }}" class="navbar-brand fw-bold d-flex align-items-center gap-2">
            <span class="erp-brand-icon text-white"><i class="bi bi-box-seam-fill"></i></span>
            <span>{{ config('app.name') }}</span>
        </a>
        <a href="{{ route('login') }}" class="btn btn-sm btn-outline-primary">Staff / Merchant Login</a>
    </div>
</nav>

<div class="container py-5" style="max-width: 780px;">
    <div class="erp-card p-4 p-md-5 mb-4">
        <h1 class="h4 fw-bold mb-1">Public Parcel Tracking</h1>
        <p class="text-muted small mb-4">Enter your tracking number (e.g., <code>CRW-20261201-000001</code>) to inspect real-time shipment milestones. Personal contact details and financial amounts remain protected.</p>

        <form method="GET" action="{{ route('public.track') }}" class="input-group input-group-lg">
            <input type="text" name="tracking_number" value="{{ $trackingNumber }}" class="form-control font-monospace" placeholder="Enter Tracking Number..." required>
            <button type="submit" class="btn btn-primary px-4"><i class="bi bi-search me-1"></i>Track</button>
        </form>
    </div>

    @if ($notFound)
        <div class="alert alert-warning shadow-sm">
            No shipment found matching tracking number <strong>{{ $trackingNumber }}</strong>. Please verify the number and try again.
        </div>
    @elseif ($result)
        <div class="erp-card p-4">
            <div class="d-flex flex-wrap justify-content-between align-items-center border-bottom pb-3 mb-4 gap-2">
                <div>
                    <div class="small text-muted">Tracking Number</div>
                    <div class="h5 fw-bold font-monospace mb-0">{{ $result['tracking_number'] }}</div>
                </div>
                <span class="badge text-bg-primary fs-6 px-3 py-2">{{ $result['current_status'] }}</span>
            </div>

            <div class="row g-3 small mb-4">
                <div class="col-6 col-md-3"><span class="text-muted d-block">Origin City</span><strong>{{ $result['origin_city'] }}</strong></div>
                <div class="col-6 col-md-3"><span class="text-muted d-block">Destination City</span><strong>{{ $result['destination_city'] }}</strong></div>
                <div class="col-6 col-md-3"><span class="text-muted d-block">Service Type</span><strong>{{ $result['booking_type'] }}</strong></div>
                <div class="col-6 col-md-3"><span class="text-muted d-block">Weight</span><strong>{{ $result['weight_kg'] }} KG</strong></div>
            </div>

            <h6 class="fw-bold mb-3">Shipment Progress</h6>
            <div class="border-start border-2 border-primary ps-3">
                @foreach ($result['timeline'] as $step)
                    <div class="mb-3 pb-2 border-bottom border-light">
                        <div class="d-flex justify-content-between">
                            <span class="fw-semibold text-primary">{{ $step['status'] }}</span>
                            <span class="small text-muted">{{ $step['timestamp'] }}</span>
                        </div>
                        <div class="small">{{ $step['location'] }}</div>
                        @if ($step['remarks'])
                            <div class="small text-muted">{{ $step['remarks'] }}</div>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>
    @endif
</div>
</body>
</html>
