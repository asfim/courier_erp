@extends('layouts.app')

@section('title', 'Transfers & Manifests')
@section('page_title', 'Inter-Branch & Hub Transfers')
@section('page_subtitle', 'Create transfers, generate manifests, dispatch vehicles, and perform mandatory destination receiving verification.')

@section('breadcrumbs')
    <li class="breadcrumb-item active">Transfers &amp; Manifests</li>
@endsection

@section('page_actions')
    @can('create', \App\Modules\Hub\Models\ParcelTransfer::class)
        <a href="{{ route('transfers.create') }}" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg me-1"></i>New Transfer</a>
    @endcan
@endsection

@section('content')
    <div class="erp-card overflow-hidden">
        @if ($transfers->isEmpty())
            <x-empty-state icon="bi-arrow-left-right" title="No transfers created yet" />
        @else
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead><tr><th>Transfer #</th><th>Manifest</th><th>Route</th><th>Expected / Rcvd / Miss</th><th>Vehicle</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
                    <tbody>
                    @foreach ($transfers as $trf)
                        <tr>
                            <td>
                                <a href="{{ route('transfers.show', $trf) }}" class="fw-bold font-monospace text-decoration-none">{{ $trf->transfer_number }}</a>
                                <div class="small text-muted">{{ \App\Modules\Hub\Models\ParcelTransfer::TYPES[$trf->transfer_type] ?? $trf->transfer_type }}</div>
                            </td>
                            <td class="small font-monospace">{{ $trf->manifest?->manifest_number ?? 'Pending' }}</td>
                            <td class="small">
                                {{ $trf->fromHub?->code ?? $trf->fromBranch?->code }} &rarr; {{ $trf->toHub?->code ?? $trf->toBranch?->code }}
                            </td>
                            <td class="small">
                                <strong>{{ $trf->expected_count }}</strong> /
                                <span class="text-success">{{ $trf->received_count }}</span> /
                                <span class="text-danger">{{ $trf->missing_count + $trf->damaged_count }}</span>
                            </td>
                            <td class="small">{{ $trf->vehicle_number ?? '—' }}</td>
                            <td>
                                @php
                                    $stClass = match($trf->status) {
                                        'completed' => 'text-bg-success',
                                        'partially_received' => 'text-bg-danger',
                                        'dispatched' => 'text-bg-primary',
                                        'approved' => 'text-bg-info',
                                        default => 'text-bg-warning',
                                    };
                                @endphp
                                <span class="badge {{ $stClass }}">{{ \App\Modules\Hub\Models\ParcelTransfer::STATUSES[$trf->status] ?? $trf->status }}</span>
                            </td>
                            <td class="text-end">
                                <a href="{{ route('transfers.show', $trf) }}" class="btn btn-sm btn-outline-primary">Manage</a>
                                @if ($trf->manifest)
                                    <a href="{{ route('transfers.manifest', $trf) }}" target="_blank" class="btn btn-sm btn-outline-dark">Manifest</a>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="p-3 border-top">{{ $transfers->links() }}</div>
        @endif
    </div>
@endsection
