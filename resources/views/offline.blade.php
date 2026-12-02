<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Offline Mode — {{ config('app.name') }}</title>
    <link rel="stylesheet" href="{{ asset('assets/vendor/bootstrap/css/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/erp.css') }}">
</head>
<body class="bg-light d-flex align-items-center justify-content-center min-vh-100 p-3">
    <div class="erp-card p-4 text-center" style="max-width: 460px;">
        <div class="fs-1 text-warning mb-2">&#9888;</div>
        <h4 class="fw-bold mb-2">Network Connection Offline</h4>
        <p class="text-muted small mb-3">
            You are currently offline. Any queued delivery confirmations, pickup collections, or barcode scans are stored locally in your browser queue and will automatically synchronize when your internet connection returns.
        </p>
        <div class="bg-light border rounded p-2 small mb-3">
            Pending queued offline actions: <strong id="offlineCount">0</strong>
        </div>
        <div class="d-flex gap-2 justify-content-center">
            <button onclick="window.location.reload()" class="btn btn-sm btn-primary">Retry Connection</button>
            <a href="{{ route('dashboard') }}" class="btn btn-sm btn-outline-secondary">Dashboard</a>
        </div>
    </div>
    <script>
        try {
            const q = JSON.parse(localStorage.getItem('erp_offline_queue_v1') || '[]');
            document.getElementById('offlineCount').textContent = String(q.length);
        } catch (e) {}
    </script>
</body>
</html>
