@extends('layouts.app')

@section('title', 'Dashboard')
@section('page_title')
    @switch($data['variant'])
        @case('delivery_man') Delivery Rider Dashboard @break
        @case('pickup_agent') Pickup Agent Dashboard @break
        @case('merchant') Merchant Portal Dashboard @break
        @case('customer') Customer Portal @break
        @case('branch') Branch Operations Dashboard @break
        @case('hub') Hub Operations Dashboard @break
        @default Enterprise Operations Dashboard
    @endswitch
@endsection
@section('page_subtitle', 'Real-time operational metrics, branch activity, and financial KPIs scoped to your permissions.')

@section('breadcrumbs')
    <li class="breadcrumb-item active">Dashboard</li>
@endsection

@section('content')
    @php
        $kpis = $data['kpis'];
        $charts = $data['charts'];
        $currencySymbol = config('erp.currency_symbol', '৳');
    @endphp

    @if ($data['variant'] === 'delivery_man' && ! empty($data['delivery_man_stats']))
        @php $dm = $data['delivery_man_stats']; @endphp
        <div class="row g-3 mb-4">
            <div class="col-6 col-md-3 col-xl-2"><div class="kpi-card"><div class="kpi-label">Today's Assigned</div><div class="kpi-value mt-1">{{ $dm['today_assigned'] }}</div></div></div>
            <div class="col-6 col-md-3 col-xl-2"><div class="kpi-card"><div class="kpi-label">Pending Delivery</div><div class="kpi-value mt-1 text-warning">{{ $dm['pending_delivery'] }}</div></div></div>
            <div class="col-6 col-md-3 col-xl-2"><div class="kpi-card"><div class="kpi-label">Out for Delivery</div><div class="kpi-value mt-1 text-primary">{{ $dm['out_for_delivery'] }}</div></div></div>
            <div class="col-6 col-md-3 col-xl-2"><div class="kpi-card"><div class="kpi-label">Delivered</div><div class="kpi-value mt-1 text-success">{{ $dm['delivered'] }}</div></div></div>
            <div class="col-6 col-md-3 col-xl-2"><div class="kpi-card"><div class="kpi-label">Failed</div><div class="kpi-value mt-1 text-danger">{{ $dm['failed'] }}</div></div></div>
            <div class="col-6 col-md-3 col-xl-2"><div class="kpi-card"><div class="kpi-label">Partial Delivered</div><div class="kpi-value mt-1 text-info">{{ $dm['partial_delivered'] }}</div></div></div>
            <div class="col-6 col-md-4"><div class="kpi-card"><div class="kpi-label">COD Collected</div><div class="kpi-value mt-1">{{ $currencySymbol }} {{ number_format((float) $dm['cod_collected'], 2) }}</div></div></div>
            <div class="col-6 col-md-4"><div class="kpi-card"><div class="kpi-label">Cash Submitted</div><div class="kpi-value mt-1 text-success">{{ $currencySymbol }} {{ number_format((float) $dm['cash_submitted'], 2) }}</div></div></div>
            <div class="col-12 col-md-4"><div class="kpi-card"><div class="kpi-label">Cash Due</div><div class="kpi-value mt-1 text-danger">{{ $currencySymbol }} {{ number_format((float) $dm['cash_due'], 2) }}</div></div></div>
        </div>
    @endif

    @if ($data['variant'] === 'merchant' && ! empty($data['merchant_wallet_stats']))
        @php $mw = $data['merchant_wallet_stats']; @endphp
        <div class="row g-3 mb-4">
            <div class="col-6 col-md-3"><div class="kpi-card"><div class="kpi-label">Available Wallet</div><div class="kpi-value mt-1 text-success">{{ $currencySymbol }} {{ number_format((float) $mw['available_balance'], 2) }}</div></div></div>
            <div class="col-6 col-md-3"><div class="kpi-card"><div class="kpi-label">Pending Settlement</div><div class="kpi-value mt-1 text-warning">{{ $currencySymbol }} {{ number_format((float) $mw['pending_settlement_balance'], 2) }}</div></div></div>
            <div class="col-6 col-md-3"><div class="kpi-card"><div class="kpi-label">Total Settled</div><div class="kpi-value mt-1 text-primary">{{ $currencySymbol }} {{ number_format((float) $mw['total_settled'], 2) }}</div></div></div>
            <div class="col-6 col-md-3"><div class="kpi-card"><div class="kpi-label">Charges Deducted</div><div class="kpi-value mt-1 text-muted">{{ $currencySymbol }} {{ number_format((float) $mw['total_charges_debited'], 2) }}</div></div></div>
        </div>
    @endif

    {{-- Dashboard Filters --}}
    <div class="erp-card p-3 mb-4">
        <form method="GET" action="{{ route('dashboard') }}" class="row g-2 align-items-end">
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold mb-1">Period</label>
                <select name="date_preset" id="dashboardDatePreset" class="form-select form-select-sm">
                    <option value="today" @selected($filters['date_preset'] === 'today')>Today</option>
                    <option value="yesterday" @selected($filters['date_preset'] === 'yesterday')>Yesterday</option>
                    <option value="last_7_days" @selected($filters['date_preset'] === 'last_7_days')>Last 7 Days</option>
                    <option value="this_month" @selected($filters['date_preset'] === 'this_month')>This Month</option>
                    <option value="last_month" @selected($filters['date_preset'] === 'last_month')>Last Month</option>
                    <option value="custom" @selected($filters['date_preset'] === 'custom')>Custom Date</option>
                </select>
            </div>
            <div class="col-6 col-md-2 custom-date-field d-none">
                <label class="form-label small fw-semibold mb-1">From</label>
                <input type="date" name="from_date" value="{{ $filters['from_date'] }}" class="form-control form-control-sm">
            </div>
            <div class="col-6 col-md-2 custom-date-field d-none">
                <label class="form-label small fw-semibold mb-1">To</label>
                <input type="date" name="to_date" value="{{ $filters['to_date'] }}" class="form-control form-control-sm">
            </div>

            @if ($filterCompanies->count() > 1)
                <div class="col-6 col-md-2">
                    <label class="form-label small fw-semibold mb-1">Company</label>
                    <select name="company_id" class="form-select form-select-sm">
                        <option value="">All Companies</option>
                        @foreach ($filterCompanies as $comp)
                            <option value="{{ $comp->id }}" @selected((int) ($filters['company_id'] ?? 0) === (int) $comp->id)>{{ $comp->name }}</option>
                        @endforeach
                    </select>
                </div>
            @endif

            @if ($filterBranches->count() > 1)
                <div class="col-6 col-md-2">
                    <label class="form-label small fw-semibold mb-1">Branch</label>
                    <select name="branch_id" class="form-select form-select-sm">
                        <option value="">All Authorized Branches</option>
                        @foreach ($filterBranches as $br)
                            <option value="{{ $br->id }}" @selected((int) ($filters['branch_id'] ?? 0) === (int) $br->id)>{{ $br->name }}</option>
                        @endforeach
                    </select>
                </div>
            @endif

            <div class="col-auto">
                <button type="submit" class="btn btn-primary btn-sm px-3"><i class="bi bi-funnel me-1"></i>Apply</button>
                <a href="{{ route('dashboard') }}" class="btn btn-outline-secondary btn-sm">Reset</a>
            </div>
        </form>
    </div>

    {{-- Parcel Lifecycle KPI Cards --}}
    <div class="row g-3 mb-4">
        @php
            $parcelCards = [
                ['label' => 'Total Parcels', 'value' => number_format($kpis['total_parcels']), 'icon' => 'bi-box-seam', 'bg' => 'bg-primary-subtle text-primary'],
                ['label' => "Today's Bookings", 'value' => number_format($kpis['today_bookings']), 'icon' => 'bi-calendar-plus', 'bg' => 'bg-info-subtle text-info'],
                ['label' => 'Pending Parcels', 'value' => number_format($kpis['pending_parcels']), 'icon' => 'bi-hourglass-split', 'bg' => 'bg-warning-subtle text-warning'],
                ['label' => 'Picked Up', 'value' => number_format($kpis['picked_up']), 'icon' => 'bi-bag-check', 'bg' => 'bg-secondary-subtle text-secondary'],
                ['label' => 'In Transit', 'value' => number_format($kpis['in_transit']), 'icon' => 'bi-truck', 'bg' => 'bg-primary-subtle text-primary'],
                ['label' => 'At Hub', 'value' => number_format($kpis['at_hub']), 'icon' => 'bi-building-gear', 'bg' => 'bg-info-subtle text-info'],
                ['label' => 'Out for Delivery', 'value' => number_format($kpis['out_for_delivery']), 'icon' => 'bi-bicycle', 'bg' => 'bg-warning-subtle text-warning'],
                ['label' => 'Delivered', 'value' => number_format($kpis['delivered']), 'icon' => 'bi-check2-circle', 'bg' => 'bg-success-subtle text-success'],
                ['label' => 'Partial Delivered', 'value' => number_format($kpis['partial_delivered']), 'icon' => 'bi-check2-square', 'bg' => 'bg-success-subtle text-success'],
                ['label' => 'Failed Delivery', 'value' => number_format($kpis['failed_delivery']), 'icon' => 'bi-x-octagon', 'bg' => 'bg-danger-subtle text-danger'],
                ['label' => 'Returned', 'value' => number_format($kpis['returned']), 'icon' => 'bi-arrow-return-left', 'bg' => 'bg-danger-subtle text-danger'],
                ['label' => 'Cancelled', 'value' => number_format($kpis['cancelled']), 'icon' => 'bi-slash-circle', 'bg' => 'bg-secondary-subtle text-secondary'],
                ['label' => 'On Hold', 'value' => number_format($kpis['on_hold']), 'icon' => 'bi-pause-circle', 'bg' => 'bg-warning-subtle text-warning'],
            ];
        @endphp
        @foreach ($parcelCards as $card)
            <div class="col-6 col-sm-4 col-lg-3 col-xl-2">
                <div class="kpi-card">
                    <div class="d-flex justify-content-between align-items-start mb-2">
                        <span class="kpi-label">{{ $card['label'] }}</span>
                        <span class="kpi-icon {{ $card['bg'] }}"><i class="bi {{ $card['icon'] }}"></i></span>
                    </div>
                    <div class="kpi-value">{{ $card['value'] }}</div>
                </div>
            </div>
        @endforeach
    </div>

    {{-- Network & Entity KPIs (Hidden from Customer/Delivery Man if restricted) --}}
    @if (! in_array($data['variant'], ['delivery_man', 'pickup_agent', 'customer'], true))
        <div class="row g-3 mb-4">
            <div class="col-6 col-md-3">
                <div class="kpi-card">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <div class="kpi-label">Total Branches</div>
                            <div class="kpi-value mt-1">{{ number_format($kpis['total_branches']) }}</div>
                        </div>
                        <span class="kpi-icon bg-primary-subtle text-primary"><i class="bi bi-diagram-3"></i></span>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="kpi-card">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <div class="kpi-label">Delivery Agents</div>
                            <div class="kpi-value mt-1">{{ number_format($kpis['total_delivery_agents']) }}</div>
                        </div>
                        <span class="kpi-icon bg-success-subtle text-success"><i class="bi bi-person-badge"></i></span>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="kpi-card">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <div class="kpi-label">Total Merchants</div>
                            <div class="kpi-value mt-1">{{ number_format($kpis['total_merchants']) }}</div>
                        </div>
                        <span class="kpi-icon bg-info-subtle text-info"><i class="bi bi-shop"></i></span>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="kpi-card">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <div class="kpi-label">Total Customers</div>
                            <div class="kpi-value mt-1">{{ number_format($kpis['total_customers']) }}</div>
                        </div>
                        <span class="kpi-icon bg-warning-subtle text-warning"><i class="bi bi-people"></i></span>
                    </div>
                </div>
            </div>
        </div>
    @endif

    {{-- Financial KPI Cards (Strict Financial Permission Check) --}}
    @if ($data['can_view_financials'])
        <div class="row g-3 mb-4">
            @php
                $financeCards = [
                    ['label' => 'Total COD Collection', 'value' => $currencySymbol.' '.number_format((float) $kpis['total_cod_collection'], 2), 'icon' => 'bi-cash-stack', 'bg' => 'bg-info-subtle text-info'],
                    ['label' => 'Merchant Payable', 'value' => $currencySymbol.' '.number_format((float) $kpis['total_merchant_payable'], 2), 'icon' => 'bi-wallet2', 'bg' => 'bg-warning-subtle text-warning'],
                    ['label' => 'Total Settled Amount', 'value' => $currencySymbol.' '.number_format((float) $kpis['total_settled_amount'], 2), 'icon' => 'bi-bank', 'bg' => 'bg-primary-subtle text-primary'],
                    ['label' => 'Delivery Revenue', 'value' => $currencySymbol.' '.number_format((float) $kpis['total_delivery_revenue'], 2), 'icon' => 'bi-graph-up-arrow', 'bg' => 'bg-success-subtle text-success'],
                    ['label' => 'Total Expenses', 'value' => $currencySymbol.' '.number_format((float) $kpis['total_expenses'], 2), 'icon' => 'bi-receipt', 'bg' => 'bg-danger-subtle text-danger'],
                    ['label' => 'Gross Profit', 'value' => $currencySymbol.' '.number_format((float) $kpis['gross_profit'], 2), 'icon' => 'bi-pie-chart', 'bg' => 'bg-success-subtle text-success'],
                    ['label' => 'Net Profit', 'value' => $currencySymbol.' '.number_format((float) $kpis['net_profit'], 2), 'icon' => 'bi-currency-exchange', 'bg' => 'bg-primary-subtle text-primary'],
                ];
            @endphp
            @foreach ($financeCards as $fCard)
                <div class="col-6 col-md-4 col-xl-3">
                    <div class="kpi-card">
                        <div class="d-flex justify-content-between align-items-start mb-2">
                            <span class="kpi-label">{{ $fCard['label'] }}</span>
                            <span class="kpi-icon {{ $fCard['bg'] }}"><i class="bi {{ $fCard['icon'] }}"></i></span>
                        </div>
                        <div class="kpi-value">{{ $fCard['value'] }}</div>
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    {{-- Charts Row --}}
    <div class="row g-3 mb-4">
        <div class="col-lg-8">
            <div class="erp-card p-3 h-100">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h6 class="fw-bold mb-0">Daily Booking, Delivery &amp; Return Trend</h6>
                    <span class="badge text-bg-light border text-dark">{{ $filters['from_date'] }} to {{ $filters['to_date'] }}</span>
                </div>
                <div style="height: 260px;">
                    <canvas id="dailyParcelChart"></canvas>
                </div>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="erp-card p-3 h-100">
                <h6 class="fw-bold mb-3">Parcel Status Distribution</h6>
                <div style="height: 260px;">
                    <canvas id="statusDistributionChart"></canvas>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-lg-6">
            <div class="erp-card p-3 h-100">
                <h6 class="fw-bold mb-3">Active Staff per Authorized Branch</h6>
                <div style="height: 240px;">
                    <canvas id="branchStaffChart"></canvas>
                </div>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="erp-card p-3 h-100">
                <h6 class="fw-bold mb-3">
                    @if ($data['can_view_financials'])
                        Monthly Revenue vs Expenses ({{ config('erp.currency') }})
                    @else
                        7-Day Authentication Security Telemetry
                    @endif
                </h6>
                <div style="height: 240px;">
                    <canvas id="{{ $data['can_view_financials'] ? 'monthlyFinanceChart' : 'loginSecurityChart' }}"></canvas>
                </div>
            </div>
        </div>
    </div>

    {{-- Live Phase 1 Database Tables: Authorized Branches & Recent Audit Trail --}}
    <div class="row g-3">
        @if (! in_array($data['variant'], ['delivery_man', 'pickup_agent', 'customer'], true))
            <div class="col-lg-6">
                <div class="erp-card p-3 h-100">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h6 class="fw-bold mb-0">Authorized Branch Network</h6>
                        @can('branches.view')
                            <a href="{{ route('branches.index') }}" class="btn btn-sm btn-outline-primary">Manage Branches</a>
                        @endcan
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover table-sm mb-0">
                            <thead>
                            <tr>
                                <th>Branch</th>
                                <th>Type</th>
                                <th>Manager</th>
                                <th>Staff</th>
                                <th>Status</th>
                            </tr>
                            </thead>
                            <tbody>
                            @forelse ($data['branch_breakdown'] as $branch)
                                <tr>
                                    <td>
                                        <div class="fw-semibold">{{ $branch->name }}</div>
                                        <div class="small text-muted">{{ $branch->code }} &bull; {{ $branch->district ?? 'N/A' }}</div>
                                    </td>
                                    <td><span class="badge text-bg-light border text-dark text-capitalize">{{ $branch->branch_type }}</span></td>
                                    <td class="small">{{ $branch->manager?->name ?? 'Unassigned' }}</td>
                                    <td class="small fw-semibold">{{ $branch->primary_users_count }}</td>
                                    <td>
                                        <span class="badge {{ $branch->operating_status === 'active' ? 'text-bg-success' : 'text-bg-secondary' }}">
                                            {{ ucfirst(str_replace('_', ' ', $branch->operating_status)) }}
                                        </span>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="text-center text-muted py-3">No branches in your current scope.</td></tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        @endif

        <div class="{{ in_array($data['variant'], ['delivery_man', 'pickup_agent', 'customer'], true) ? 'col-12' : 'col-lg-6' }}">
            <div class="erp-card p-3 h-100">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h6 class="fw-bold mb-0">Recent Activity &amp; Audit Events</h6>
                    @can('audit_logs.view')
                        <a href="{{ route('audit-logs.index') }}" class="btn btn-sm btn-outline-secondary">View All</a>
                    @endcan
                </div>
                <div class="table-responsive">
                    <table class="table table-hover table-sm mb-0">
                        <thead>
                        <tr>
                            <th>Time</th>
                            <th>Event</th>
                            <th>Actor</th>
                            <th>Description</th>
                        </tr>
                        </thead>
                        <tbody>
                        @forelse ($data['recent_audits'] as $audit)
                            <tr>
                                <td class="small text-nowrap">{{ $audit->created_at?->format('d M, H:i') }}</td>
                                <td><span class="badge text-bg-light border text-dark">{{ $audit->event }}</span></td>
                                <td class="small">{{ $audit->user?->name ?? 'System' }}</td>
                                <td class="small text-muted">{{ $audit->description }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-center text-muted py-3">No activity recorded for this period.</td></tr>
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
    const chartData = @json($charts);

    const dailyCtx = document.getElementById('dailyParcelChart');
    if (dailyCtx) {
        new Chart(dailyCtx, {
            type: 'line',
            data: {
                labels: chartData.daily_labels,
                datasets: [
                    { label: 'Bookings', data: chartData.daily_bookings, borderColor: '#2563eb', backgroundColor: 'rgba(37, 99, 235, 0.1)', tension: 0.3, fill: true },
                    { label: 'Delivered', data: chartData.daily_delivered, borderColor: '#16a34a', tension: 0.3 },
                    { label: 'Returned', data: chartData.daily_returned, borderColor: '#dc2626', tension: 0.3 }
                ]
            },
            options: { responsive: true, maintainAspectRatio: false, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } }
        });
    }

    const statusCtx = document.getElementById('statusDistributionChart');
    if (statusCtx) {
        const statusValues = Object.values(chartData.status_distribution);
        const hasValues = statusValues.some(v => v > 0);
        new Chart(statusCtx, {
            type: 'doughnut',
            data: {
                labels: hasValues ? Object.keys(chartData.status_distribution) : ['No Parcels Yet (Phase 2)'],
                datasets: [{
                    data: hasValues ? statusValues : [1],
                    backgroundColor: hasValues
                        ? ['#f59e0b', '#6366f1', '#2563eb', '#0ea5e9', '#8b5cf6', '#16a34a', '#ef4444', '#dc2626', '#64748b']
                        : ['#e2e8f0']
                }]
            },
            options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom', labels: { boxWidth: 12 } } } }
        });
    }

    const branchCtx = document.getElementById('branchStaffChart');
    if (branchCtx) {
        new Chart(branchCtx, {
            type: 'bar',
            data: {
                labels: chartData.branch_labels,
                datasets: [{
                    label: 'Primary Assigned Staff',
                    data: chartData.branch_staff_counts,
                    backgroundColor: '#2563eb',
                    borderRadius: 6
                }]
            },
            options: { responsive: true, maintainAspectRatio: false, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } }
        });
    }

    const financeCtx = document.getElementById('monthlyFinanceChart');
    if (financeCtx) {
        new Chart(financeCtx, {
            type: 'bar',
            data: {
                labels: chartData.monthly_finance_labels,
                datasets: [
                    { label: 'Revenue', data: chartData.monthly_revenue, backgroundColor: '#16a34a', borderRadius: 6 },
                    { label: 'Expenses', data: chartData.monthly_expense, backgroundColor: '#ef4444', borderRadius: 6 }
                ]
            },
            options: { responsive: true, maintainAspectRatio: false, scales: { y: { beginAtZero: true } } }
        });
    }

    const loginCtx = document.getElementById('loginSecurityChart');
    if (loginCtx) {
        new Chart(loginCtx, {
            type: 'bar',
            data: {
                labels: chartData.login_labels,
                datasets: [
                    { label: 'Successful Logins', data: chartData.login_success, backgroundColor: '#16a34a', borderRadius: 4 },
                    { label: 'Failed / Locked', data: chartData.login_failed, backgroundColor: '#dc2626', borderRadius: 4 }
                ]
            },
            options: { responsive: true, maintainAspectRatio: false, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } }
        });
    }
});
</script>
@endpush
