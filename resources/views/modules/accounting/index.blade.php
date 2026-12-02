@extends('layouts.app')

@section('title', 'Double-Entry Accounting & General Ledger')
@section('page_title', 'Double-Entry Accounting & Finance')
@section('page_subtitle', 'Chart of Accounts, general journal vouchers, operating incomes & expenses, period locking, and financial statements.')

@section('breadcrumbs')
    <li class="breadcrumb-item active">Accounting &amp; GL</li>
@endsection

@section('page_actions')
    <a href="{{ route('accounting.reports') }}" class="btn btn-outline-primary btn-sm">
        <i class="bi bi-file-earmark-spreadsheet me-1"></i>Trial Balance / P&amp;L / Balance Sheet
    </a>
    @can('create', \App\Modules\Accounting\Models\JournalEntry::class)
        <a href="{{ route('accounting.journals.create') }}" class="btn btn-primary btn-sm">
            <i class="bi bi-plus-lg me-1"></i>New Voucher / Journal
        </a>
    @endcan
@endsection

@section('content')
    @php $sym = config('erp.currency_symbol', '৳'); @endphp

    <div class="row g-3 mb-4">
        <div class="col-6 col-md-3"><div class="kpi-card"><div class="kpi-label">MTD Revenue (GL)</div><div class="kpi-value mt-1 text-success">{{ $sym }} {{ number_format((float) $pnlThisMonth['total_income'], 2) }}</div></div></div>
        <div class="col-6 col-md-3"><div class="kpi-card"><div class="kpi-label">MTD Expenses (GL)</div><div class="kpi-value mt-1 text-danger">{{ $sym }} {{ number_format((float) $pnlThisMonth['total_expense'], 2) }}</div></div></div>
        <div class="col-6 col-md-3"><div class="kpi-card"><div class="kpi-label">MTD Net Profit</div><div class="kpi-value mt-1 text-primary">{{ $sym }} {{ number_format((float) $pnlThisMonth['net_profit'], 2) }}</div></div></div>
        <div class="col-6 col-md-3"><div class="kpi-card"><div class="kpi-label">Active GL Accounts</div><div class="kpi-value mt-1">{{ $accounts->where('is_active', true)->count() }}</div></div></div>
    </div>

    <ul class="nav nav-tabs mb-3" role="tablist">
        <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tabJournals" type="button">Journals &amp; Vouchers ({{ $journals->total() }})</button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabCoa" type="button">Chart of Accounts ({{ $accounts->count() }})</button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabIncExp" type="button">Income &amp; Expenses</button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabPeriods" type="button">Fiscal Periods ({{ $periods->count() }})</button></li>
    </ul>

    <div class="tab-content">
        {{-- Tab 1: Journals --}}
        <div class="tab-pane fade show active" id="tabJournals">
            <div class="erp-card p-3 mb-3">
                <form method="GET" action="{{ route('accounting.index') }}" class="row g-2 align-items-end">
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold mb-1">Voucher Type</label>
                        <select name="voucher_type" class="form-select form-select-sm">
                            <option value="">All Voucher Types</option>
                            @foreach (\App\Modules\Accounting\Models\JournalEntry::VOUCHER_TYPES as $k => $lbl)
                                <option value="{{ $k }}" @selected($voucherType === $k)>{{ $lbl }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-auto">
                        <button type="submit" class="btn btn-sm btn-primary">Filter</button>
                        <a href="{{ route('accounting.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
                    </div>
                </form>
            </div>

            <div class="erp-card overflow-hidden">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 small">
                        <thead class="table-light">
                            <tr><th>Entry #</th><th>Date</th><th>Type</th><th>Description</th><th class="text-end">Debit</th><th class="text-end">Credit</th><th>Status</th><th class="text-end">Action</th></tr>
                        </thead>
                        <tbody>
                            @forelse ($journals as $jnl)
                                <tr>
                                    <td class="font-monospace fw-semibold">
                                        <a href="{{ route('accounting.journals.show', $jnl) }}" class="text-decoration-none">{{ $jnl->entry_number }}</a>
                                    </td>
                                    <td>{{ optional($jnl->entry_date)->format('d M Y') }}</td>
                                    <td>{{ \App\Modules\Accounting\Models\JournalEntry::VOUCHER_TYPES[$jnl->voucher_type] ?? $jnl->voucher_type }}</td>
                                    <td>{{ $jnl->description }}</td>
                                    <td class="text-end fw-semibold">{{ $sym }} {{ number_format((float) $jnl->total_debit, 2) }}</td>
                                    <td class="text-end fw-semibold">{{ $sym }} {{ number_format((float) $jnl->total_credit, 2) }}</td>
                                    <td>
                                        <span class="badge {{ $jnl->status === 'posted' ? 'text-bg-success' : ($jnl->status === 'reversed' ? 'text-bg-warning' : 'text-bg-secondary') }}">
                                            {{ ucfirst($jnl->status) }}
                                        </span>
                                    </td>
                                    <td class="text-end"><a href="{{ route('accounting.journals.show', $jnl) }}" class="btn btn-sm btn-outline-primary">View</a></td>
                                </tr>
                            @empty
                                <tr><td colspan="8" class="text-center py-4 text-muted">No journal entries posted yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($journals->hasPages())
                    <div class="p-3 border-top">{{ $journals->links() }}</div>
                @endif
            </div>
        </div>

        {{-- Tab 2: Chart of Accounts --}}
        <div class="tab-pane fade" id="tabCoa">
            @can('create', \App\Modules\Accounting\Models\Account::class)
                <div class="erp-card p-4 mb-4">
                    <h6 class="fw-bold mb-3">Create Custom Ledger Account</h6>
                    <form method="POST" action="{{ route('accounting.accounts.store') }}" class="row g-2 align-items-end">
                        @csrf
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold mb-1">Account Group *</label>
                            <select name="account_group_id" class="form-select form-select-sm" required>
                                @foreach ($groups as $g)
                                    <option value="{{ $g->id }}">{{ $g->code }} - {{ $g->name }} ({{ ucfirst($g->nature) }})</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-6 col-md-2">
                            <label class="form-label small fw-semibold mb-1">Code *</label>
                            <input type="text" name="code" class="form-control form-control-sm text-uppercase" placeholder="5090" required>
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label small fw-semibold mb-1">Account Name *</label>
                            <input type="text" name="name" class="form-control form-control-sm" placeholder="Packing Supplies Expense" required>
                        </div>
                        <div class="col-6 col-md-2">
                            <label class="form-label small fw-semibold mb-1">Type *</label>
                            <select name="account_type" class="form-select form-select-sm" required>
                                @foreach (['cash', 'bank', 'mobile_wallet', 'receivable', 'payable', 'revenue', 'expense', 'equity', 'other'] as $t)
                                    <option value="{{ $t }}">{{ ucfirst(str_replace('_', ' ', $t)) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-6 col-md-2">
                            <button type="submit" class="btn btn-sm btn-primary w-100">Add Account</button>
                        </div>
                    </form>
                </div>
            @endcan

            <div class="erp-card overflow-hidden">
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle mb-0 small">
                        <thead class="table-light">
                            <tr><th>Code</th><th>Account Name</th><th>Group / Nature</th><th>Normal</th><th class="text-end">Current Balance</th><th class="text-end">Ledger</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($accounts as $acct)
                                @php $balRow = $balanceMap->get($acct->id); @endphp
                                <tr>
                                    <td class="font-monospace fw-semibold">{{ $acct->code }}</td>
                                    <td class="fw-semibold">{{ $acct->name }} @if($acct->is_system)<span class="badge text-bg-light border">System</span>@endif</td>
                                    <td>{{ $acct->group?->name }} <span class="text-muted">({{ ucfirst($acct->group?->nature ?? '') }})</span></td>
                                    <td class="text-uppercase">{{ $acct->normal_balance }}</td>
                                    <td class="text-end font-monospace fw-semibold">{{ $sym }} {{ number_format((float) ($balRow['net_balance'] ?? $acct->opening_balance), 2) }}</td>
                                    <td class="text-end"><a href="{{ route('accounting.accounts.show', $acct) }}" class="btn btn-sm btn-outline-secondary">View GL</a></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        {{-- Tab 3: Direct Operating Income & Expense --}}
        <div class="tab-pane fade" id="tabIncExp">
            <div class="row g-4">
                <div class="col-lg-6">
                    @can('create', \App\Modules\Accounting\Models\JournalEntry::class)
                        <div class="erp-card p-4 mb-3">
                            <h6 class="fw-bold text-success mb-3">Record Operating Income</h6>
                            <form method="POST" action="{{ route('accounting.incomes.store') }}" class="row g-2">
                                @csrf
                                <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                                <div class="col-6">
                                    <label class="form-label small fw-semibold mb-1">Category *</label>
                                    <select name="category" class="form-select form-select-sm" required>
                                        @foreach (\App\Modules\Accounting\Models\Income::CATEGORIES as $k => $lbl)
                                            <option value="{{ $k }}">{{ $lbl }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-6">
                                    <label class="form-label small fw-semibold mb-1">Date *</label>
                                    <input type="date" name="income_date" value="{{ now()->toDateString() }}" class="form-control form-control-sm" required>
                                </div>
                                <div class="col-6">
                                    <label class="form-label small fw-semibold mb-1">Branch</label>
                                    <select name="branch_id" class="form-select form-select-sm">
                                        <option value="">Head Office / All</option>
                                        @foreach ($branches as $br)
                                            <option value="{{ $br->id }}">{{ $br->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-6">
                                    <label class="form-label small fw-semibold mb-1">Amount ({{ $sym }}) *</label>
                                    <input type="number" step="0.01" min="0.01" name="amount" class="form-control form-control-sm" required>
                                </div>
                                <div class="col-12">
                                    <input type="text" name="description" class="form-control form-control-sm" placeholder="Income description" required>
                                </div>
                                <div class="col-12">
                                    <button type="submit" class="btn btn-sm btn-success w-100">Record Income &amp; Post Voucher</button>
                                </div>
                            </form>
                        </div>
                    @endcan

                    <div class="erp-card overflow-hidden">
                        <div class="p-3 border-bottom"><h6 class="fw-bold mb-0">Recent Incomes ({{ $incomes->count() }})</h6></div>
                        <div class="table-responsive">
                            <table class="table table-sm mb-0 small">
                                <thead class="table-light"><tr><th>Income #</th><th>Date</th><th>Category</th><th class="text-end">Amount</th></tr></thead>
                                <tbody>
                                    @forelse ($incomes as $inc)
                                        <tr>
                                            <td class="font-monospace">{{ $inc->income_number }}</td>
                                            <td>{{ optional($inc->income_date)->format('d M Y') }}</td>
                                            <td>{{ ucfirst(str_replace('_', ' ', $inc->category)) }}<div class="text-muted">{{ $inc->description }}</div></td>
                                            <td class="text-end fw-semibold text-success">{{ $sym }} {{ number_format((float) $inc->amount, 2) }}</td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="4" class="text-center py-3 text-muted">No incomes recorded yet.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="col-lg-6">
                    @can('create', \App\Modules\Accounting\Models\JournalEntry::class)
                        <div class="erp-card p-4 mb-3">
                            <h6 class="fw-bold text-danger mb-3">Record Operating Expense</h6>
                            <form method="POST" action="{{ route('accounting.expenses.store') }}" class="row g-2">
                                @csrf
                                <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                                <div class="col-6">
                                    <label class="form-label small fw-semibold mb-1">Category *</label>
                                    <select name="category" class="form-select form-select-sm" required>
                                        @foreach (\App\Modules\Accounting\Models\Expense::CATEGORIES as $k => $lbl)
                                            <option value="{{ $k }}">{{ $lbl }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-6">
                                    <label class="form-label small fw-semibold mb-1">Date *</label>
                                    <input type="date" name="expense_date" value="{{ now()->toDateString() }}" class="form-control form-control-sm" required>
                                </div>
                                <div class="col-6">
                                    <label class="form-label small fw-semibold mb-1">Branch</label>
                                    <select name="branch_id" class="form-select form-select-sm">
                                        <option value="">Head Office / All</option>
                                        @foreach ($branches as $br)
                                            <option value="{{ $br->id }}">{{ $br->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-6">
                                    <label class="form-label small fw-semibold mb-1">Amount ({{ $sym }}) *</label>
                                    <input type="number" step="0.01" min="0.01" name="amount" class="form-control form-control-sm" required>
                                </div>
                                <div class="col-12">
                                    <input type="text" name="description" class="form-control form-control-sm" placeholder="Expense voucher description" required>
                                </div>
                                <div class="col-12">
                                    <button type="submit" class="btn btn-sm btn-danger w-100">Record Expense &amp; Post Voucher</button>
                                </div>
                            </form>
                        </div>
                    @endcan

                    <div class="erp-card overflow-hidden">
                        <div class="p-3 border-bottom"><h6 class="fw-bold mb-0">Recent Expenses ({{ $expenses->count() }})</h6></div>
                        <div class="table-responsive">
                            <table class="table table-sm mb-0 small">
                                <thead class="table-light"><tr><th>Expense #</th><th>Date</th><th>Category</th><th class="text-end">Amount</th></tr></thead>
                                <tbody>
                                    @forelse ($expenses as $exp)
                                        <tr>
                                            <td class="font-monospace">{{ $exp->expense_number }}</td>
                                            <td>{{ optional($exp->expense_date)->format('d M Y') }}</td>
                                            <td>{{ ucfirst(str_replace('_', ' ', $exp->category)) }}<div class="text-muted">{{ $exp->description }}</div></td>
                                            <td class="text-end fw-semibold text-danger">{{ $sym }} {{ number_format((float) $exp->amount, 2) }}</td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="4" class="text-center py-3 text-muted">No expenses recorded yet.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- Tab 4: Accounting Periods --}}
        <div class="tab-pane fade" id="tabPeriods">
            <div class="erp-card overflow-hidden">
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0 small">
                        <thead class="table-light"><tr><th>Fiscal Year</th><th>Period</th><th>Dates</th><th>Status</th><th class="text-end">Control</th></tr></thead>
                        <tbody>
                            @foreach ($periods as $per)
                                <tr>
                                    <td class="fw-semibold">{{ $per->fiscalYear?->name }}</td>
                                    <td>{{ $per->name }}</td>
                                    <td>{{ optional($per->start_date)->format('d M Y') }} &ndash; {{ optional($per->end_date)->format('d M Y') }}</td>
                                    <td>
                                        <span class="badge {{ $per->is_locked ? 'text-bg-danger' : 'text-bg-success' }}">
                                            {{ $per->is_locked ? 'Locked (Closed)' : 'Open' }}
                                        </span>
                                    </td>
                                    <td class="text-end">
                                        @can('manageSettings', \App\Modules\Accounting\Models\JournalEntry::class)
                                            <form method="POST" action="{{ route('accounting.periods.toggle-lock', $per) }}" class="d-inline">
                                                @csrf
                                                <button type="submit" class="btn btn-sm {{ $per->is_locked ? 'btn-outline-success' : 'btn-outline-danger' }}">
                                                    {{ $per->is_locked ? 'Unlock Period' : 'Lock Period' }}
                                                </button>
                                            </form>
                                        @endcan
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endsection
