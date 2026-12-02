@extends('layouts.app')

@section('title', $report['meta']['title'])
@section('page_title', $report['meta']['title'])
@section('page_subtitle', $report['meta']['description'])

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('reports.index') }}">Reports</a></li>
    <li class="breadcrumb-item active">{{ $report['meta']['title'] }}</li>
@endsection

@section('page_actions')
    @php($q = request()->query())
    @can('reports.export')
        <a href="{{ route('reports.csv', array_merge(['reportKey' => $report['meta']['key']], $q)) }}" class="btn btn-sm btn-outline-success">
            <i class="bi bi-download me-1"></i>Export CSV
        </a>
    @endcan
    @can('reports.print')
        <a href="{{ route('reports.print', array_merge(['reportKey' => $report['meta']['key']], $q)) }}" target="_blank" class="btn btn-sm btn-outline-primary">
            <i class="bi bi-printer me-1"></i>Print / Save PDF
        </a>
    @endcan
@endsection

@section('content')
    <div class="erp-card p-3 mb-4">
        <form method="GET" action="{{ route('reports.show', $report['meta']['key']) }}" class="row g-2 align-items-end">
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold mb-1">Preset</label>
                <select name="date_preset" class="form-select form-select-sm" id="dashboardDatePreset">
                    <option value="today" @selected($filters['date_preset'] === 'today')>Today</option>
                    <option value="yesterday" @selected($filters['date_preset'] === 'yesterday')>Yesterday</option>
                    <option value="last_7_days" @selected($filters['date_preset'] === 'last_7_days')>Last 7 Days</option>
                    <option value="this_month" @selected($filters['date_preset'] === 'this_month')>This Month</option>
                    <option value="last_month" @selected($filters['date_preset'] === 'last_month')>Last Month</option>
                    <option value="custom" @selected($filters['date_preset'] === 'custom')>Custom Dates</option>
                </select>
            </div>
            <div class="col-6 col-md-2 custom-date-field">
                <label class="form-label small fw-semibold mb-1">From</label>
                <input type="date" name="from_date" value="{{ $filters['from_date'] }}" class="form-control form-control-sm">
            </div>
            <div class="col-6 col-md-2 custom-date-field">
                <label class="form-label small fw-semibold mb-1">To</label>
                <input type="date" name="to_date" value="{{ $filters['to_date'] }}" class="form-control form-control-sm">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold mb-1">Branch</label>
                <select name="branch_id" class="form-select form-select-sm">
                    <option value="">All Authorized</option>
                    @foreach ($branches as $br)
                        <option value="{{ $br->id }}" @selected((int) $filters['branch_id'] === (int) $br->id)>{{ $br->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold mb-1">Merchant</label>
                <select name="merchant_id" class="form-select form-select-sm">
                    <option value="">All Merchants</option>
                    @foreach ($merchants as $m)
                        <option value="{{ $m->id }}" @selected((int) $filters['merchant_id'] === (int) $m->id)>{{ $m->business_name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-12 col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-primary flex-grow-1">Apply Filter</button>
                <a href="{{ route('reports.show', $report['meta']['key']) }}" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>

    @if (! empty($report['totals']))
        <div class="row g-3 mb-4">
            @foreach ($report['totals'] as $lbl => $val)
                <div class="col-6 col-md-3">
                    <div class="kpi-card">
                        <div class="kpi-label">{{ $lbl }}</div>
                        <div class="kpi-value mt-1">{{ $val }}</div>
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    <div class="erp-card overflow-hidden">
        <div class="card-header bg-white d-flex justify-content-between align-items-center small py-2">
            <span class="fw-semibold">Period: {{ $filters['from_date'] }} to {{ $filters['to_date'] }}</span>
            <span class="text-muted">{{ count($report['rows']) }} row(s)</span>
        </div>
        <div class="table-responsive">
            <table class="table table-sm table-hover align-middle mb-0 small">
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
                        <tr><td colspan="{{ max(1, count($report['columns'])) }}" class="text-center py-4 text-muted">No matching data found for this filter range.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
