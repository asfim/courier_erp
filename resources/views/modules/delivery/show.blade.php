@extends('layouts.app')

@section('title', 'Delivery '.$delivery->assignment_number)
@section('page_title', $delivery->assignment_number.' — '.$delivery->parcel?->tracking_number)
@section('page_subtitle', 'Status: '.(\App\Modules\Delivery\Models\DeliveryAssignment::STATUSES[$delivery->status] ?? $delivery->status).' • Rider: '.$delivery->agent?->name)

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('deliveries.index') }}">Deliveries</a></li>
    <li class="breadcrumb-item active">{{ $delivery->assignment_number }}</li>
@endsection

@section('content')
    @if (session('delivery_otps_once'))
        <div class="alert alert-info shadow-sm small mb-4">
            <strong>Customer Delivery OTP:</strong>
            @foreach (session('delivery_otps_once') as $otpRow)
                <code class="fs-5 ms-2 user-select-all">{{ $otpRow['otp'] }}</code>
            @endforeach
        </div>
    @endif

    <div class="row g-4">
        <div class="col-lg-7">
            <div class="erp-card p-4 mb-4">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h6 class="fw-bold mb-0">Recipient &amp; COD Details</h6>
                    <span class="badge text-bg-dark">COD: {{ config('erp.currency_symbol') }} {{ number_format((float) ($delivery->parcel?->cod_amount ?? 0), 2) }}</span>
                </div>
                <dl class="row small mb-0">
                    <dt class="col-4 text-muted">Receiver</dt><dd class="col-8 fw-semibold">{{ $delivery->parcel?->receiver_name }} ({{ $delivery->parcel?->receiver_phone }})</dd>
                    <dt class="col-4 text-muted">Address</dt><dd class="col-8">{{ $delivery->parcel?->receiver_address }} @if($delivery->parcel?->receiver_landmark) — {{ $delivery->parcel->receiver_landmark }} @endif</dd>
                    <dt class="col-4 text-muted">Product</dt><dd class="col-8">{{ $delivery->parcel?->product_description }} ({{ $delivery->parcel?->weight_kg }} KG)</dd>
                    <dt class="col-4 text-muted">Payment Type</dt><dd class="col-8 text-uppercase">{{ $delivery->parcel?->payment_type }}</dd>
                    <dt class="col-4 text-muted">Route / Date</dt><dd class="col-8 mb-0">{{ $delivery->route_name ?? 'Standard' }} &bull; {{ $delivery->scheduled_date?->format('d M Y') }}</dd>
                </dl>
            </div>

            @if ($delivery->is_active && in_array($delivery->status, ['assigned', 'reattempt_scheduled'], true))
                @can('execute', $delivery)
                    <div class="erp-card p-4 mb-4 border-primary">
                        <div class="d-flex justify-content-between align-items-center">
                            <span class="small fw-semibold">Ready to depart with this parcel? Mark Out for Delivery:</span>
                            <form action="{{ route('deliveries.out-for-delivery', $delivery) }}" method="POST">
                                @csrf
                                <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-bicycle me-1"></i>Start Out for Delivery</button>
                            </form>
                        </div>
                    </div>
                @endcan
            @endif

            @if ($delivery->is_active && $delivery->status === 'out_for_delivery')
                @can('execute', $delivery)
                    <div class="erp-card p-4 mb-4">
                        <h6 class="fw-bold text-success mb-3"><i class="bi bi-check2-circle me-2"></i>Confirm Delivery &amp; Capture Proof of Delivery (POD)</h6>
                        <form action="{{ route('deliveries.confirm', $delivery) }}" method="POST" enctype="multipart/form-data" id="podConfirmForm" data-loading>
                            @csrf
                            <input type="hidden" name="idempotency_key" value="{{ $idempotencyKey }}">
                            <input type="hidden" name="signature_data" id="signatureDataInput">

                            <div class="row g-3 mb-3">
                                <div class="col-md-4">
                                    <label class="form-label small fw-semibold">Delivery Outcome *</label>
                                    <select name="outcome" id="podOutcome" class="form-select form-select-sm" required>
                                        <option value="delivered">Delivered (Full)</option>
                                        <option value="partial_delivered">Partial Delivered</option>
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small fw-semibold">Customer OTP *</label>
                                    <input type="text" name="otp" class="form-control form-control-sm font-monospace" placeholder="6-digit OTP" required>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small fw-semibold">COD Collected Amount</label>
                                    <input type="number" step="0.01" min="0" name="collected_amount" class="form-control form-control-sm" value="{{ $delivery->parcel?->cod_amount ?? '0.00' }}">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small fw-semibold">Receiver Name *</label>
                                    <input type="text" name="receiver_name" class="form-control form-control-sm" value="{{ old('receiver_name', $delivery->parcel?->receiver_name) }}" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small fw-semibold">Relation</label>
                                    <input type="text" name="receiver_relation" class="form-control form-control-sm" value="Self" placeholder="Self / Family / Security">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small fw-semibold">GPS Latitude</label>
                                    <input type="number" step="0.0000001" name="latitude" id="gpsLat" class="form-control form-control-sm">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small fw-semibold">GPS Longitude</label>
                                    <input type="number" step="0.0000001" name="longitude" id="gpsLng" class="form-control form-control-sm">
                                </div>
                                <div class="col-md-4 d-flex align-items-end">
                                    <button type="button" class="btn btn-sm btn-outline-secondary w-100" id="captureGpsBtn"><i class="bi bi-geo-alt me-1"></i>Capture GPS</button>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small fw-semibold">Delivery Proof Photo</label>
                                    <input type="file" name="photo" class="form-control form-control-sm" accept="image/*">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small fw-semibold">Remarks</label>
                                    <input type="text" name="remarks" class="form-control form-control-sm" placeholder="Handed over safely">
                                </div>
                                <div class="col-12">
                                    <div class="d-flex justify-content-between align-items-center mb-1">
                                        <label class="form-label small fw-semibold mb-0">Customer Signature Pad</label>
                                        <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none" id="clearSignatureBtn">Clear Signature</button>
                                    </div>
                                    <canvas id="signatureCanvas" width="520" height="130" class="border rounded bg-white w-100" style="touch-action: none;"></canvas>
                                </div>
                            </div>

                            <button type="submit" class="btn btn-success w-100">Confirm Delivery &amp; Save POD</button>
                        </form>
                    </div>

                    <div class="erp-card p-4 border-danger">
                        <h6 class="fw-bold text-danger mb-3"><i class="bi bi-x-octagon me-2"></i>Report Failed Delivery</h6>
                        <form action="{{ route('deliveries.fail', $delivery) }}" method="POST" class="row g-2" data-loading>
                            @csrf
                            <div class="col-md-5">
                                <select name="failed_reason" class="form-select form-select-sm" required>
                                    @foreach ($failedReasons as $reason)
                                        <option value="{{ $reason }}">{{ $reason }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-4">
                                <input type="date" name="next_reattempt_date" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-3">
                                <button type="submit" class="btn btn-sm btn-outline-danger w-100">Mark Failed</button>
                            </div>
                            <div class="col-12">
                                <input type="text" name="remarks" class="form-control form-control-sm" placeholder="Failure details...">
                            </div>
                        </form>
                    </div>
                @endcan
            @endif

            @if ($delivery->is_active && $delivery->status === 'failed')
                @can('execute', $delivery)
                    <div class="erp-card p-4 mb-4 border-warning">
                        <h6 class="fw-bold mb-3">Schedule Reattempt</h6>
                        <form action="{{ route('deliveries.reattempt', $delivery) }}" method="POST" class="row g-2">
                            @csrf
                            <div class="col-md-4"><input type="date" name="scheduled_date" class="form-control form-control-sm" value="{{ now()->addDay()->toDateString() }}" required></div>
                            <div class="col-md-5"><input type="text" name="notes" class="form-control form-control-sm" placeholder="Customer confirmed tomorrow morning"></div>
                            <div class="col-md-3"><button type="submit" class="btn btn-sm btn-warning w-100">Schedule Reattempt</button></div>
                        </form>
                    </div>
                @endcan
            @endif

            @if ($delivery->is_active && $agents->isNotEmpty())
                @can('assign', \App\Modules\Delivery\Models\DeliveryAssignment::class)
                    <div class="erp-card p-4 mt-4">
                        <h6 class="fw-bold mb-3">Reassign to Another Delivery Agent</h6>
                        <form action="{{ route('deliveries.reassign', $delivery) }}" method="POST" class="row g-2">
                            @csrf
                            <div class="col-md-5">
                                <select name="delivery_agent_id" class="form-select form-select-sm" required>
                                    @foreach ($agents as $ag)
                                        <option value="{{ $ag->id }}">{{ $ag->name }} (Load: {{ $ag->active_load }})</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-4"><input type="date" name="scheduled_date" class="form-control form-control-sm" value="{{ now()->toDateString() }}" required></div>
                            <div class="col-md-3"><button type="submit" class="btn btn-sm btn-outline-primary w-100">Reassign</button></div>
                        </form>
                    </div>
                @endcan
            @endif
        </div>

        <div class="col-lg-5">
            @if ($delivery->proofOfDelivery)
                <div class="erp-card p-4 mb-4 border-success">
                    <h6 class="fw-bold text-success mb-3"><i class="bi bi-patch-check-fill me-1"></i>Proof of Delivery</h6>
                    <dl class="row small mb-2">
                        <dt class="col-5 text-muted">Received By</dt><dd class="col-7 fw-semibold">{{ $delivery->proofOfDelivery->receiver_name }} ({{ $delivery->proofOfDelivery->receiver_relation }})</dd>
                        <dt class="col-5 text-muted">OTP Verified</dt><dd class="col-7">{!! $delivery->proofOfDelivery->otp_verified ? '<span class="badge text-bg-success">Verified</span>' : '<span class="badge text-bg-secondary">N/A</span>' !!}</dd>
                        <dt class="col-5 text-muted">Delivered At</dt><dd class="col-7">{{ $delivery->proofOfDelivery->delivered_at?->format('d M Y, h:i A') }}</dd>
                        @if ($delivery->proofOfDelivery->latitude)
                            <dt class="col-5 text-muted">GPS Location</dt><dd class="col-7 font-monospace">{{ $delivery->proofOfDelivery->latitude }}, {{ $delivery->proofOfDelivery->longitude }}</dd>
                        @endif
                    </dl>
                    @if ($delivery->proofOfDelivery->signature_data)
                        <div class="border rounded p-2 bg-white text-center mb-2">
                            <img src="{{ $delivery->proofOfDelivery->signature_data }}" alt="Receiver Signature" style="max-height: 110px;">
                        </div>
                    @endif
                    @if ($delivery->proofOfDelivery->photo_path)
                        <div class="text-center">
                            <img src="{{ asset('storage/'.$delivery->proofOfDelivery->photo_path) }}" alt="POD Photo" class="img-fluid rounded border" style="max-height: 180px;">
                        </div>
                    @endif
                </div>
            @endif

            <div class="erp-card p-4">
                <h6 class="fw-bold mb-3">Delivery Attempt History ({{ $delivery->attempts->count() }})</h6>
                @forelse ($delivery->attempts as $att)
                    <div class="small border-bottom pb-2 mb-2">
                        <div class="d-flex justify-content-between">
                            <strong>Attempt #{{ $att->attempt_number }} — {{ strtoupper($att->outcome) }}</strong>
                            <span class="text-muted">{{ $att->attempted_at?->format('d M, H:i') }}</span>
                        </div>
                        @if ($att->failed_reason)
                            <div class="text-danger fw-semibold">{{ $att->failed_reason }}</div>
                        @endif
                        <div class="text-muted">{{ $att->remarks }}</div>
                    </div>
                @empty
                    <p class="small text-muted mb-0">No delivery attempts logged yet.</p>
                @endforelse
            </div>
        </div>
    </div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    document.getElementById('captureGpsBtn')?.addEventListener('click', () => {
        if (!navigator.geolocation) return alert('Geolocation not supported by browser.');
        navigator.geolocation.getCurrentPosition(pos => {
            document.getElementById('gpsLat').value = pos.coords.latitude.toFixed(7);
            document.getElementById('gpsLng').value = pos.coords.longitude.toFixed(7);
        });
    });

    const canvas = document.getElementById('signatureCanvas');
    const sigInput = document.getElementById('signatureDataInput');
    if (canvas && sigInput) {
        const ctx = canvas.getContext('2d');
        let drawing = false;
        let hasDrawn = false;
        ctx.lineWidth = 2;
        ctx.strokeStyle = '#0f172a';

        const getPos = (e) => {
            const rect = canvas.getBoundingClientRect();
            const clientX = e.touches ? e.touches[0].clientX : e.clientX;
            const clientY = e.touches ? e.touches[0].clientY : e.clientY;
            return { x: (clientX - rect.left) * (canvas.width / rect.width), y: (clientY - rect.top) * (canvas.height / rect.height) };
        };

        const start = (e) => { drawing = true; hasDrawn = true; const p = getPos(e); ctx.beginPath(); ctx.moveTo(p.x, p.y); };
        const move = (e) => { if (!drawing) return; const p = getPos(e); ctx.lineTo(p.x, p.y); ctx.stroke(); };
        const end = () => { drawing = false; if (hasDrawn) sigInput.value = canvas.toDataURL('image/png'); };

        canvas.addEventListener('mousedown', start);
        canvas.addEventListener('mousemove', move);
        window.addEventListener('mouseup', end);
        canvas.addEventListener('touchstart', start, { passive: true });
        canvas.addEventListener('touchmove', move, { passive: true });
        canvas.addEventListener('touchend', end);

        document.getElementById('clearSignatureBtn')?.addEventListener('click', () => {
            ctx.clearRect(0, 0, canvas.width, canvas.height);
            sigInput.value = '';
            hasDrawn = false;
        });
    }
});
</script>
@endpush
