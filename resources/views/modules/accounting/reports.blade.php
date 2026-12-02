@extends('layouts.app')

@section('title', 'Financial Statements')
@section('page_title', 'Trial Balance, Profit & Loss & Balance Sheet')
@section('page_subtitle', 'Real-time financial statements compiled strictly from immutable General Ledger entries.')

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('accounting.index') }}">Accounting</a></li>
    <li class="breadcrumb-item active">Financial Statements</li>
@endsection

@section('page_actions')
    <a href="{{ route('accounting.index') }}" class="btn btn-outline-secondary btn-sm d-print-none">Back to Accounting</a>
    <button type="button" onclick="window.print()" class="btn btn-sm btn-primary d-print-none"><i class="bi bi-printer me-1"></i>Print Reports</button>
@endsection

@section('content')
    @php $sym = config('erp.currency_symbol', '৳'); @endphp

    <div class="erp-card p-3 mb-4 d-print-none">
        <form method="GET" action="{{ route('accounting.reports') }}" class="row g-2 align-items-end">
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold mb-1">P&amp;L From</label>
                <input type="date" name="from_date" value="{{ $fromDate }}" class="form-control form-control-sm">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold mb-1">As Of / To Date</label>
                <input type="date" name="as_of_date" value="{{ $asOfDate }}" class="form-control form-control-sm">
            </div>
            @if ($branches->count() > 1)
                <div class="col-md-3">
                    <label class="form-label small fw-semibold mb-1">Branch Scope</label>
                    <select name="branch_id" class="form-select form-select-sm">
                        <option value="">All Branches (Consolidated)</option>
                        @foreach ($branches as $br)
                            <option value="{{ $br->id }}" @selected((int) $branchId === (int) $br->id)>{{ $br->name }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
            <div class="col-auto">
                <button type="submit" class="btn btn-sm btn-primary px-3">Run Statements</button>
            </div>
        </form>
    </div>

    <div class="row g-4">
        {{-- Trial Balance --}}
        <div class="col-lg-12">
            <div class="erp-card overflow-hidden">
                <div class="p-3 border-bottom d-flex justify-content-between align-items-center">
                    <h6 class="fw-bold mb-0">1. Trial Balance (As of {{ $asOfDate }})</h6>
                    <span class="badge {{ $trialBalance['is_balanced'] ? 'text-bg-success' : 'text-bg-danger' }}">
                        {{ $trialBalance['is_balanced'] ? 'Balanced (Dr = Cr)' : 'Unbalanced' }}
                    </span>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm mb-0 small">
                        <thead class="table-light">
                            <tr><th>Code</th><th>Account Name</th><th>Nature</th><th class="text-end">Closing Debit</th><th class="text-end">Closing Credit</th></tr>
                        </thead>
                        <tbody>
                            @forelse ($trialBalance['rows'] as $row)
                                <tr>
                                    <td class="font-monospace">{{ $row['account']->code }}</td>
                                    <td class="fw-semibold">{{ $row['account']->name }}</td>
                                    <td class="text-capitalize">{{ $row['nature'] }}</td>
                                    <td class="text-end">{{ (float) $row['closing_debit'] > 0 ? $sym.' '.number_format((float) $row['closing_debit'], 2) : '—' }}</td>
                                    <td class="text-end">{{ (float) $row['closing_credit'] > 0 ? $sym.' '.number_format((float) $row['closing_credit'], 2) : '—' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="text-center py-3 text-muted">No GL activity as of {{ $asOfDate }}.</td></tr>
                            @endforelse
                        </tbody>
                        <tfoot class="table-light fw-bold">
                            <tr>
                                <td colspan="3" class="text-end">Grand Total</td>
                                <td class="text-end">{{ $sym }} {{ number_format((float) $trialBalance['total_debit'], 2) }}</td>
                                <td class="text-end">{{ $sym }} {{ number_format((float) $trialBalance['total_credit'], 2) }}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </div>

        {{-- Profit & Loss --}}
        <div class="col-lg-6">
            <div class="erp-card p-4 h-100">
                <h6 class="fw-bold mb-3">2. Profit &amp; Loss ({{ $fromDate }} to {{ $asOfDate }})</h6>
                <div class="small fw-semibold text-success mb-1">Operating Income</div>
                <table class="table table-sm small mb-3">
                    <tbody>
                        @forelse ($profitAndLoss['income_accounts'] as $inc)
                            <tr><td>{{ $inc['account']->code }} - {{ $inc['account']->name }}</td><td class="text-end">{{ $sym }} {{ number_format((float) $inc['amount'], 2) }}</td></tr>
                        @empty
                            <tr><td colspan="2" class="text-muted">No revenue recorded</td></tr>
                        @endforelse
                        <tr class="table-light fw-bold"><td>Total Income</td><td class="text-end text-success">{{ $sym }} {{ number_format((float) $profitAndLoss['total_income'], 2) }}</td></tr>
                    </tbody>
                </table>

                <div class="small fw-semibold text-danger mb-1">Operating Expenses</div>
                <table class="table table-sm small mb-3">
                    <tbody>
                        @forelse ($profitAndLoss['expense_accounts'] as $exp)
                            <tr><td>{{ $exp['account']->code }} - {{ $exp['account']->name }}</td><td class="text-end">{{ $sym }} {{ number_format((float) $exp['amount'], 2) }}</td></tr>
                        @empty
                            <tr><td colspan="2" class="text-muted">No expenses recorded</td></tr>
                        @endforelse
                        <tr class="table-light fw-bold"><td>Total Expenses</td><td class="text-end text-danger">{{ $sym }} {{ number_format((float) $profitAndLoss['total_expense'], 2) }}</td></tr>
                    </tbody>
                </table>

                <div class="d-flex justify-content-between border-top pt-2 fs-6 fw-bold">
                    <span>Net Profit / (Loss)</span>
                    <span class="{{ (float) $profitAndLoss['net_profit'] >= 0 ? 'text-primary' : 'text-danger' }}">{{ $sym }} {{ number_format((float) $profitAndLoss['net_profit'], 2) }}</span>
                </div>
            </div>
        </div>

        {{-- Balance Sheet --}}
        <div class="col-lg-6">
            <div class="erp-card p-4 h-100">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h6 class="fw-bold mb-0">3. Balance Sheet (As of {{ $asOfDate }})</h6>
                    <span class="badge {{ $balanceSheet['is_balanced'] ? 'text-bg-success' : 'text-bg-danger' }}">
                        {{ $balanceSheet['is_balanced'] ? 'Assets = L + E' : 'Mismatch' }}
                    </span>
                </div>
                <div class="small fw-semibold text-primary mb-1">Assets</div>
                <table class="table table-sm small mb-3">
                    <tbody>
                        @foreach ($balanceSheet['assets'] as $row)
                            <tr><td>{{ $row['account']->code }} - {{ $row['account']->name }}</td><td class="text-end">{{ $sym }} {{ number_format((float) $row['amount'], 2) }}</td></tr>
                        @endforeach
                        <tr class="table-light fw-bold"><td>Total Assets</td><td class="text-end">{{ $sym }} {{ number_format((float) $balanceSheet['total_assets'], 2) }}</td></tr>
                    </tbody>
                </table>

                <div class="small fw-semibold text-muted mb-1">Liabilities &amp; Equity</div>
                <table class="table table-sm small mb-2">
                    <tbody>
                        @foreach ($balanceSheet['liabilities'] as $row)
                            <tr><td>{{ $row['account']->code }} - {{ $row['account']->name }}</td><td class="text-end">{{ $sym }} {{ number_format((float) $row['amount'], 2) }}</td></tr>
                        @endforeach
                        @foreach ($balanceSheet['equities'] as $row)
                            <tr><td>{{ $row['account']->code }} - {{ $row['account']->name }}</td><td class="text-end">{{ $sym }} {{ number_format((float) $row['amount'], 2) }}</td></tr>
                        @endforeach
                        <tr><td>Retained / Current Net Profit</td><td class="text-end">{{ $sym }} {{ number_format((float) $balanceSheet['current_net_profit'], 2) }}</td></tr>
                        <tr class="table-light fw-bold"><td>Total Liabilities &amp; Equity</td><td class="text-end">{{ $sym }} {{ number_format((float) $balanceSheet['total_liabilities_and_equity'], 2) }}</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
