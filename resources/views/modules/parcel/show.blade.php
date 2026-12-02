@extends('layouts.app')

@section('title', 'Parcel '.$parcel->tracking_number)
@section('page_title', $parcel->tracking_number)
@section('page_subtitle', 'Status: '.$parcel->current_status.' • Booked: '.$parcel->created_at?->format('d M Y, h:i A'))

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('parcels.index') }}">Parcels</a></li>
    <li class="breadcrumb-item active">{{ $parcel->tracking_number }}</li>
@endsection

@section('page_actions')
    @can('create', \App\Modules\Parcel\Models\Parcel::class)
        <a href="{{ route('parcels.create', ['duplicate' => $parcel->id]) }}" class="btn btn-sm btn-outline-secondary">Duplicate</a>
    @endcan
    @can('update', $parcel)
        <a href="{{ route('parcels.edit', $parcel) }}" class="btn btn-sm btn-outline-primary">Edit Booking</a>
    @endcan
    @if (in_array($parcel->current_status, \App\Modules\ReturnExchange\Services\ReturnExchangeService::RETURNABLE_PARCEL_STATUSES, true))
        @can('create', \App\Modules\ReturnExchange\Models\ReturnRequest::class)
            <a href="{{ route('returns.create', ['parcel_id' => $parcel->id]) }}" class="btn btn-sm btn-outline-warning">Return / Exchange</a>
        @endcan
    @endif
    @can('print', $parcel)
        <a href="{{ route('parcels.label', ['parcel' => $parcel, 'format' => 'thermal']) }}" target="_blank" class="btn btn-sm btn-outline-dark"><i class="bi bi-upc-scan me-1"></i>Thermal Label</a>
        <a href="{{ route('parcels.label', ['parcel' => $parcel, 'format' => 'a4']) }}" target="_blank" class="btn btn-sm btn-outline-dark">A4 Label</a>
        <a href="{{ route('parcels.invoice', $parcel) }}" target="_blank" class="btn btn-sm btn-outline-info">Invoice</a>
    @endcan
    @can('cancel', $parcel)
        <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#cancelParcelModal">Cancel Parcel</button>
    @endcan
@endsection

@section('content')
    <div class="row g-4">
        <div class="col-lg-7">
            <div class="row g-3 mb-4">
                <div class="col-md-6">
                    <div class="erp-card p-3 h-100">
                        <h6 class="fw-bold text-primary small text-uppercase mb-2">Sender Information</h6>
                        <div class="fw-semibold">{{ $parcel->sender_name }}</div>
                        <div class="small text-muted">{{ $parcel->sender_phone }}</div>
                        <div class="small mt-1">{{ $parcel->sender_address }}</div>
                        @if ($parcel->merchant)
                            <div class="mt-2"><span class="badge text-bg-light border text-dark">Merchant: {{ $parcel->merchant->business_name }}</span></div>
                        @endif
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="erp-card p-3 h-100">
                        <h6 class="fw-bold text-primary small text-uppercase mb-2">Receiver Information</h6>
                        <div class="fw-semibold">{{ $parcel->receiver_name }}</div>
                        <div class="small text-muted">{{ $parcel->receiver_phone }}</div>
                        <div class="small mt-1">{{ $parcel->receiver_address }}</div>
                        @if ($parcel->receiver_landmark)
                            <div class="small text-muted mt-1">Landmark: {{ $parcel->receiver_landmark }}</div>
                        @endif
                    </div>
                </div>
            </div>

            <div class="erp-card p-4 mb-4">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h6 class="fw-bold mb-0">Shipment &amp; Pricing Snapshot (Booking-Time Frozen)</h6>
                    <span class="badge {{ $parcel->approval_status === 'approved' ? 'text-bg-success' : ($parcel->approval_status === 'pending' ? 'text-bg-warning' : 'text-bg-danger') }}">
                        Approval: {{ ucfirst($parcel->approval_status) }}
                    </span>
                </div>
                <div class="row g-3 small mb-3">
                    <div class="col-md-4"><span class="text-muted d-block">Product</span><strong>{{ $parcel->product_description }}</strong></div>
                    <div class="col-md-4"><span class="text-muted d-block">Category / Type</span><strong>{{ ucfirst($parcel->parcel_category) }} / {{ ucfirst(str_replace('_', ' ', $parcel->booking_type)) }}</strong></div>
                    <div class="col-md-4"><span class="text-muted d-block">Weight &amp; Qty</span><strong>{{ $parcel->weight_kg }} KG ({{ $parcel->quantity }} pcs)</strong></div>
                    <div class="col-md-4"><span class="text-muted d-block">Origin Branch</span><strong>{{ $parcel->originBranch?->name }}</strong></div>
                    <div class="col-md-4"><span class="text-muted d-block">Destination Branch</span><strong>{{ $parcel->destinationBranch?->name ?? 'TBD' }}</strong></div>
                    <div class="col-md-4"><span class="text-muted d-block">Payment / COD</span><strong>{{ strtoupper($parcel->payment_type) }} &bull; {{ config('erp.currency_symbol') }} {{ number_format((float) $parcel->cod_amount, 2) }}</strong></div>
                </div>

                @if ($parcel->charge)
                    <div class="table-responsive border rounded">
                        <table class="table table-sm mb-0 small">
                            <thead class="table-light"><tr><th>Zone</th><th>Delivery</th><th>Extra KG</th><th>COD Fee</th><th>Surcharges</th><th>Discount</th><th>Total Charge</th><th>Merchant Net</th></tr></thead>
                            <tbody>
                            <tr>
                                <td class="text-uppercase">{{ $parcel->charge->pricing_zone }}</td>
                                <td>{{ number_format((float) $parcel->charge->delivery_charge, 2) }}</td>
                                <td>{{ number_format((float) $parcel->charge->extra_weight_charge, 2) }}</td>
                                <td>{{ number_format((float) $parcel->charge->cod_charge, 2) }}</td>
                                <td>{{ number_format((float) ($parcel->charge->fragile_charge + $parcel->charge->express_charge + $parcel->charge->packaging_charge + $parcel->charge->insurance_charge + $parcel->charge->remote_charge), 2) }}</td>
                                <td class="text-danger">-{{ number_format((float) $parcel->charge->discount_amount, 2) }} @if($parcel->charge->promo_code)<span class="badge text-bg-light border font-monospace">{{ $parcel->charge->promo_code }}</span>@endif</td>
                                <td class="fw-bold text-primary">{{ config('erp.currency_symbol') }} {{ number_format((float) $parcel->charge->total_charge, 2) }}</td>
                                <td class="fw-bold text-success">{{ config('erp.currency_symbol') }} {{ number_format((float) $parcel->charge->merchant_net_payable, 2) }}</td>
                            </tr>
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>

            @if ($parcel->approval_status === 'pending')
                @can('approve', $parcel)
                    <div class="erp-card p-3 mb-4 border-warning">
                        <div class="d-flex justify-content-between align-items-center">
                            <span class="small fw-semibold">This booking requires operational approval before dispatch.</span>
                            <div class="d-flex gap-2">
                                <form action="{{ route('parcels.approve', $parcel) }}" method="POST">
                                    @csrf <input type="hidden" name="decision" value="approved">
                                    <button type="submit" class="btn btn-sm btn-success">Approve</button>
                                </form>
                                <form action="{{ route('parcels.approve', $parcel) }}" method="POST">
                                    @csrf <input type="hidden" name="decision" value="rejected">
                                    <button type="submit" class="btn btn-sm btn-outline-danger">Reject</button>
                                </form>
                            </div>
                        </div>
                    </div>
                @endcan
            @endif

            @if ($allowedNextStatuses !== [])
                @can('transitionStatus', $parcel)
                    <div class="erp-card p-4">
                        <h6 class="fw-bold mb-3"><i class="bi bi-arrow-repeat me-2 text-primary"></i>Update Parcel Status (State-Validated)</h6>
                        <form action="{{ route('parcels.transition', $parcel) }}" method="POST" enctype="multipart/form-data" data-loading>
                            @csrf
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label small fw-semibold">Allowed Next Status *</label>
                                    <select name="new_status" class="form-select form-select-sm" required>
                                        @foreach ($allowedNextStatuses as $st)
                                            <option value="{{ $st }}">{{ $st }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label small fw-semibold">GPS Latitude</label>
                                    <input type="number" step="0.0000001" name="latitude" class="form-control form-control-sm">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label small fw-semibold">GPS Longitude</label>
                                    <input type="number" step="0.0000001" name="longitude" class="form-control form-control-sm">
                                </div>
                                <div class="col-md-7">
                                    <label class="form-label small fw-semibold">Remarks</label>
                                    <input type="text" name="remarks" class="form-control form-control-sm" placeholder="Operational scan note or reason">
                                </div>
                                <div class="col-md-5">
                                    <label class="form-label small fw-semibold">Proof Image (Optional)</label>
                                    <input type="file" name="proof_image" class="form-control form-control-sm" accept="image/*">
                                </div>
                                <div class="col-12">
                                    <button type="submit" class="btn btn-sm btn-primary px-3">Record Status Transition</button>
                                </div>
                            </div>
                        </form>
                    </div>
                @endcan
            @endif
        </div>

        <div class="col-lg-5">
            <div class="erp-card p-4">
                <h6 class="fw-bold mb-3"><i class="bi bi-clock-history me-2 text-primary"></i>Immutable Tracking Timeline</h6>
                <div class="border-start border-2 border-primary-subtle ps-3">
                    @foreach ($parcel->statusHistories as $hist)
                        <div class="mb-3 pb-2 border-bottom border-light">
                            <div class="d-flex justify-content-between align-items-center">
                                <span class="badge text-bg-primary">{{ $hist->new_status }}</span>
                                <span class="small text-muted">{{ $hist->created_at?->format('d M Y, h:i A') }}</span>
                            </div>
                            <div class="small mt-1">
                                <strong>{{ $hist->branch?->name ?? 'System' }}</strong>
                                @if ($hist->updater) &bull; by {{ $hist->updater->name }} @endif
                            </div>
                            @if ($hist->remarks)
                                <div class="small text-muted">{{ $hist->remarks }}</div>
                            @endif
                            @if ($hist->latitude && $hist->longitude)
                                <div class="small text-muted font-monospace">GPS: {{ $hist->latitude }}, {{ $hist->longitude }}</div>
                            @endif
                        </div>
                    @endforeach
                </div>
                <div class="mt-3 pt-2 border-top small text-muted">
                    Public Tracking URL: <a href="{{ route('public.track.show', $parcel->tracking_number) }}" target="_blank">{{ route('public.track.show', $parcel->tracking_number) }}</a>
                </div>
            </div>
        </div>
    </div>

    @can('cancel', $parcel)
        <div class="modal fade" id="cancelParcelModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog">
                <div class="modal-content">
                    <form action="{{ route('parcels.cancel', $parcel) }}" method="POST" data-loading>
                        @csrf
                        <div class="modal-header">
                            <h6 class="modal-title fw-bold">Cancel Parcel {{ $parcel->tracking_number }}</h6>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body">
                            <label class="form-label small fw-semibold">Cancellation Reason *</label>
                            <textarea name="cancellation_reason" rows="2" class="form-control" required placeholder="Reason for cancelling this parcel..."></textarea>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">Close</button>
                            <button type="submit" class="btn btn-sm btn-danger">Confirm Cancellation</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endcan
@endsection
