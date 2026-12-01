@extends('layouts.app')

@section('title', 'Barcode & QR Scanner Console')
@section('page_title', 'Barcode & QR Scanner Console')
@section('page_subtitle', 'Supports USB keyboard-wedge barcode scanners, mobile camera scanning, and idempotent state verification.')

@section('breadcrumbs')
    <li class="breadcrumb-item active">Scanner Console</li>
@endsection

@section('content')
    <div class="row g-4">
        <div class="col-lg-5">
            <div class="erp-card p-4 mb-3">
                <h6 class="fw-bold text-primary mb-3"><i class="bi bi-upc-scan me-2"></i>Scan Parcel Barcode / QR</h6>
                <form action="{{ route('scans.store') }}" method="POST" id="barcodeScanForm">
                    @csrf
                    <input type="hidden" name="idempotency_key" id="scanIdempotencyKey" value="{{ (string) \Illuminate\Support\Str::uuid() }}">

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Scan Action *</label>
                        <select name="scan_type" class="form-select" required>
                            @foreach ($scanActions as $key => $targetStatus)
                                <option value="{{ $key }}" @selected(old('scan_type') === $key)>{{ ucwords(str_replace('_', ' ', $key)) }} &rarr; {{ $targetStatus }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Branch Context</label>
                            <select name="branch_id" class="form-select form-select-sm">
                                <option value="">Auto / None</option>
                                @foreach ($branches as $br)
                                    <option value="{{ $br->id }}" @selected((int) old('branch_id', $activeBranchId ?? 0) === (int) $br->id)>{{ $br->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Hub Context (For Hub Scans)</label>
                            <select name="hub_id" class="form-select form-select-sm">
                                <option value="">None</option>
                                @foreach ($hubs as $h)
                                    <option value="{{ $h->id }}" @selected((int) old('hub_id') === (int) $h->id)>{{ $h->name }} ({{ $h->code }})</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Tracking Number / Barcode *</label>
                        <input type="text" name="barcode_value" id="barcodeInput" class="form-control form-control-lg font-monospace" value="{{ old('barcode_value') }}" placeholder="Scan or type CRW-..." required autofocus>
                        <div class="form-text">USB scanners automatically submit on Enter.</div>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-md-5">
                            <label class="form-label small fw-semibold">Input Method</label>
                            <select name="scan_method" id="scanMethod" class="form-select form-select-sm">
                                <option value="usb_scanner">USB Scanner</option>
                                <option value="manual">Manual Entry</option>
                                <option value="camera">Mobile Camera</option>
                            </select>
                        </div>
                        <div class="col-md-7">
                            <label class="form-label small fw-semibold">Remarks</label>
                            <input type="text" name="remarks" class="form-control form-control-sm" placeholder="Optional scan note">
                        </div>
                    </div>

                    <div class="d-flex gap-2">
                        <button type="submit" class="btn btn-primary flex-grow-1"><i class="bi bi-check2-circle me-1"></i>Process Scan</button>
                        <button type="button" class="btn btn-outline-dark" id="toggleCameraBtn"><i class="bi bi-camera"></i> Camera</button>
                    </div>
                </form>

                <div id="cameraPreviewWrap" class="mt-3 d-none">
                    <video id="cameraVideo" class="w-100 rounded border bg-dark" autoplay playsinline style="max-height: 220px;"></video>
                    <div class="small text-muted mt-1" id="cameraStatus">Initializing camera barcode detector...</div>
                </div>
            </div>
        </div>

        <div class="col-lg-7">
            <div class="erp-card overflow-hidden">
                <div class="p-3 border-bottom"><h6 class="fw-bold mb-0">Recent Barcode Scans</h6></div>
                <div class="table-responsive">
                    <table class="table table-hover table-sm mb-0">
                        <thead><tr><th>Time</th><th>Tracking #</th><th>Scan Type</th><th>Facility</th><th>Method</th><th>Operator</th></tr></thead>
                        <tbody>
                        @forelse ($recentScans as $sc)
                            <tr>
                                <td class="small text-nowrap">{{ $sc->scanned_at?->format('d M, H:i:s') }}</td>
                                <td><a href="{{ route('parcels.show', $sc->parcel_id) }}" class="fw-semibold font-monospace text-decoration-none">{{ $sc->barcode_value }}</a></td>
                                <td><span class="badge text-bg-light border text-dark">{{ $sc->scan_type }}</span></td>
                                <td class="small">{{ $sc->hub?->name ?? $sc->branch?->name ?? '—' }}</td>
                                <td class="small text-muted">{{ $sc->scan_method }}</td>
                                <td class="small">{{ $sc->scanner?->name }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center text-muted py-4">No scans recorded yet.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const camBtn = document.getElementById('toggleCameraBtn');
    const wrap = document.getElementById('cameraPreviewWrap');
    const video = document.getElementById('cameraVideo');
    const statusEl = document.getElementById('cameraStatus');
    const barcodeInput = document.getElementById('barcodeInput');
    const methodSel = document.getElementById('scanMethod');
    let stream = null;

    camBtn?.addEventListener('click', async () => {
        if (stream) {
            stream.getTracks().forEach(t => t.stop());
            stream = null;
            wrap.classList.add('d-none');
            return;
        }
        wrap.classList.remove('d-none');
        if (!('BarcodeDetector' in window)) {
            statusEl.textContent = 'Browser BarcodeDetector API not available here; use USB scanner or manual entry.';
            return;
        }
        try {
            stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
            video.srcObject = stream;
            methodSel.value = 'camera';
            const detector = new BarcodeDetector({ formats: ['code_128', 'qr_code'] });
            statusEl.textContent = 'Point camera at parcel barcode or QR code...';
            const tick = async () => {
                if (!stream) return;
                try {
                    const codes = await detector.detect(video);
                    if (codes.length > 0) {
                        barcodeInput.value = codes[0].rawValue;
                        document.getElementById('barcodeScanForm').submit();
                        return;
                    }
                } catch (e) {}
                requestAnimationFrame(tick);
            };
            requestAnimationFrame(tick);
        } catch (err) {
            statusEl.textContent = 'Camera access denied or unavailable: ' + err.message;
        }
    });
});
</script>
@endpush
