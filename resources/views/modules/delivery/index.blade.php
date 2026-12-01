@extends('layouts.app')

@section('title', 'Delivery Management')
@section('page_title', auth()->user()->hasRole('Delivery Man') ? 'My Assigned Delivery Parcels' : 'Delivery Operations & Dispatch')
@section('page_subtitle', 'Track assigned deliveries, customer OTP verification, Proof of Delivery, failed attempts, and rider loads.')

@section('breadcrumbs')
    <li class="breadcrumb-item active">Deliveries</li>
@endsection

@section('page_actions')
    @can('assign', \App\Modules\Delivery\Models\DeliveryAssignment::class)
        <a href="{{ route('deliveries.assign.form') }}" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg me-1"></i>Assign / Bulk Assign</a>
    @endcan
@endsection

@section('content')
    @if (session('delivery_otps_once'))
        <div class="alert alert-info shadow-sm small mb-4">
            <div class="fw-bold mb-1"><i class="bi bi-key me-1"></i>One-Time Customer Delivery OTP(s) Generated</div>
            <div class="row g-2">
                @foreach (session('delivery_otps_once') as $otpRow)
                    <div class="col-md-4">
                        <div class="bg-white p-2 border rounded">
                            <span class="font-monospace fw-semibold">{{ $otpRow['tracking_number'] }}</span>:
                            <code class="fs-6 ms-1 user-select-all">{{ $otpRow['otp'] }}</code>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    @if ($agentLoads->isNotEmpty())
        <div class="erp-card p-3 mb-4">
            <h6 class="fw-bold mb-2">Delivery Agent Load &amp; Cash-in-Hand</h6>
            <div class="row g-2">
                @foreach ($agentLoads as $ag)
                    <div class="col-6 col-md-3">
                        <div class="border rounded p-2 bg-light small">
                            <div class="fw-semibold">{{ $ag->name }}</div>
                            <div class="text-muted">Active Load: <strong>{{ $ag->active_load }}</strong> &bull; Cash: <strong>{{ config('erp.currency_symbol') }} {{ $ag->cash_in_hand }}</strong></div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    <div class="erp-card p-3 mb-3">
        <form method="GET" action="{{ route('deliveries.index') }}" class="row g-2 align-items-center">
            <div class="col-md-4">
                <input type="text" name="search" value="{{ request('search') }}" class="form-control form-control-sm" placeholder="Assignment #, tracking #, receiver phone...">
            </div>
            <div class="col-md-3">
                <select name="status" class="form-select form-select-sm">
                    <option value="">All Statuses</option>
                    @foreach (\App\Modules\Delivery\Models\DeliveryAssignment::STATUSES as $k => $lbl)
                        <option value="{{ $k }}" @selected(request('status') === $k)>{{ $lbl }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-sm btn-primary">Filter</button>
                <a href="{{ route('deliveries.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>

    <div class="erp-card overflow-hidden">
        @if ($assignments->isEmpty())
            <x-empty-state icon="bi-bicycle" title="No delivery assignments found" />
        @else
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead><tr><th>Assignment #</th><th>Parcel</th><th>Receiver / Area</th><th>Agent</th><th>COD</th><th>Attempts</th><th>Status</th><th class="text-end">Action</th></tr></thead>
                    <tbody>
                    @foreach ($assignments as $dlv)
                        <tr>
                            <td>
                                <a href="{{ route('deliveries.show', $dlv) }}" class="fw-bold font-monospace text-decoration-none">{{ $dlv->assignment_number }}</a>
                                <div class="small text-muted">{{ $dlv->scheduled_date?->format('d M Y') }}</div>
                            </td>
                            <td class="small font-monospace">{{ $dlv->parcel?->tracking_number }}</td>
                            <td class="small">
                                <div class="fw-semibold">{{ $dlv->parcel?->receiver_name }}</div>
                                <div class="text-muted">{{ $dlv->parcel?->receiver_phone }} &bull; {{ $dlv->parcel?->receiverArea?->name ?? $dlv->delivery_area ?? 'N/A' }}</div>
                            </td>
                            <td class="small">{{ $dlv->agent?->name }}</td>
                            <td class="small fw-semibold">{{ config('erp.currency_symbol') }} {{ number_format((float) ($dlv->parcel?->cod_amount ?? 0), 2) }}</td>
                            <td class="small">{{ $dlv->attempt_count }}</td>
                            <td>
                                @php
                                    $stClass = match($dlv->status) {
                                        'delivered', 'partial_delivered' => 'text-bg-success',
                                        'failed' => 'text-bg-danger',
                                        'out_for_delivery' => 'text-bg-primary',
                                        default => 'text-bg-light border text-dark',
                                    };
                                @endphp
                                <span class="badge {{ $stClass }}">{{ \App\Modules\Delivery\Models\DeliveryAssignment::STATUSES[$dlv->status] ?? $dlv->status }}</span>
                            </td>
                            <td class="text-end">
                                <a href="{{ route('deliveries.show', $dlv) }}" class="btn btn-sm btn-outline-primary">Manage / POD</a>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="p-3 border-top">{{ $assignments->links() }}</div>
        @endif
    </div>
@endsection
