@extends('layouts.app')

@section('title', 'Missing & Damaged Parcel Report')
@section('page_title', 'Missing & Damaged Parcel Discrepancies')
@section('page_subtitle', 'Parcels flagged missing or damaged during inter-branch and hub receiving verification.')

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('hubs.index') }}">Hubs</a></li>
    <li class="breadcrumb-item active">Discrepancies</li>
@endsection

@section('content')
    <div class="erp-card overflow-hidden">
        @if ($discrepancies->isEmpty())
            <x-empty-state icon="bi-check2-all" title="Zero Missing or Damaged Parcels" message="All verified transfers matched expected parcel manifests." />
        @else
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead><tr><th>Transfer #</th><th>Tracking #</th><th>Issue</th><th>Notes</th><th>Verified By</th><th>Date</th></tr></thead>
                    <tbody>
                    @foreach ($discrepancies as $item)
                        <tr>
                            <td><a href="{{ route('transfers.show', $item->transfer) }}" class="font-monospace fw-semibold text-decoration-none">{{ $item->transfer->transfer_number }}</a></td>
                            <td><a href="{{ route('parcels.show', $item->parcel) }}" class="font-monospace text-decoration-none">{{ $item->parcel->tracking_number }}</a></td>
                            <td><span class="badge {{ $item->receive_status === 'missing' ? 'text-bg-danger' : 'text-bg-warning' }}">{{ strtoupper($item->receive_status) }}</span></td>
                            <td class="small">{{ $item->damage_notes ?? '—' }}</td>
                            <td class="small">{{ $item->receiver?->name }}</td>
                            <td class="small text-muted">{{ $item->received_at?->format('d M Y, H:i') }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="p-3 border-top">{{ $discrepancies->links() }}</div>
        @endif
    </div>
@endsection
