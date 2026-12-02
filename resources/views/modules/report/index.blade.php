@extends('layouts.app')

@section('title', 'Reports & Analytics')
@section('page_title', 'Business Intelligence & Reports Hub')
@section('page_subtitle', 'Run multi-filter operational, financial, merchant, HR, fleet, and SLA reports with CSV and Print/PDF export.')

@section('breadcrumbs')
    <li class="breadcrumb-item active">Reports</li>
@endsection

@section('content')
    @forelse ($groupedCatalog as $category => $reports)
        <div class="mb-4">
            <h6 class="text-uppercase text-muted small fw-bold mb-2">{{ $category }}</h6>
            <div class="row g-3">
                @foreach ($reports as $key => $meta)
                    <div class="col-md-6 col-xl-4">
                        <div class="erp-card p-3 h-100 d-flex flex-column justify-content-between">
                            <div>
                                <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                                    <h6 class="fw-bold mb-0">{{ $meta['title'] }}</h6>
                                    <span class="badge text-bg-light border font-monospace small">{{ $key }}</span>
                                </div>
                                <p class="small text-muted mb-3">{{ $meta['description'] }}</p>
                            </div>
                            <div class="d-flex gap-2">
                                <a href="{{ route('reports.show', $key) }}" class="btn btn-sm btn-primary flex-grow-1">Open Report</a>
                                @can('reports.export')
                                    <a href="{{ route('reports.csv', $key) }}" class="btn btn-sm btn-outline-secondary" title="Export CSV">
                                        <i class="bi bi-file-earmark-spreadsheet"></i>
                                    </a>
                                @endcan
                                @can('reports.print')
                                    <a href="{{ route('reports.print', $key) }}" target="_blank" class="btn btn-sm btn-outline-secondary" title="Print / PDF">
                                        <i class="bi bi-printer"></i>
                                    </a>
                                @endcan
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @empty
        <div class="erp-card p-4 text-center text-muted">No reports available for your role permissions.</div>
    @endforelse
@endsection
