@extends('layouts.app')

@section('title', 'Payslip '.$payroll->payroll_number)
@section('page_title', 'Salary Payslip: '.$payroll->payroll_number)

@section('page_actions')
    <button type="button" onclick="window.print()" class="btn btn-sm btn-primary d-print-none"><i class="bi bi-printer me-1"></i>Print Payslip</button>
@endsection

@section('content')
    @php $sym = config('erp.currency_symbol', '৳'); @endphp

    <div class="erp-card p-4">
        <div class="d-flex justify-content-between border-bottom pb-3 mb-3">
            <div>
                <h5 class="fw-bold mb-1">{{ $payroll->company?->name ?? config('app.name') }}</h5>
                <div class="small text-muted">Payroll Period: <strong>{{ $payroll->payroll_month }}</strong></div>
            </div>
            <div class="text-end small">
                <div class="font-monospace fw-bold fs-6">{{ $payroll->payroll_number }}</div>
                <span class="badge text-bg-secondary">{{ strtoupper($payroll->status) }}</span>
            </div>
        </div>

        <div class="row g-3 small mb-4">
            <div class="col-md-6">
                <div><strong>Employee:</strong> {{ $payroll->employee?->full_name }} ({{ $payroll->employee?->employee_code }})</div>
                <div><strong>Department / Branch:</strong> {{ $payroll->employee?->department?->name ?? '—' }} / {{ $payroll->branch?->name ?? 'HQ' }}</div>
            </div>
            <div class="col-md-6 text-md-end">
                <div><strong>Payment Method:</strong> {{ strtoupper(str_replace('_', ' ', $payroll->payment_method)) }}</div>
                <div><strong>Reference:</strong> {{ $payroll->payment_reference ?: 'Pending' }}</div>
            </div>
        </div>

        <table class="table table-sm table-bordered small mb-0">
            <thead class="table-light"><tr><th>Component</th><th class="text-end">Amount</th></tr></thead>
            <tbody>
                <tr><td>Basic Salary</td><td class="text-end">{{ $sym }} {{ number_format((float) $payroll->basic_salary, 2) }}</td></tr>
                <tr><td>House &amp; Transport Allowances</td><td class="text-end">{{ $sym }} {{ number_format((float) $payroll->allowances, 2) }}</td></tr>
                <tr><td>Delivery Rider Commissions</td><td class="text-end">{{ $sym }} {{ number_format((float) $payroll->delivery_commission, 2) }}</td></tr>
                <tr><td>Pickup Agent Commissions</td><td class="text-end">{{ $sym }} {{ number_format((float) $payroll->pickup_commission, 2) }}</td></tr>
                <tr><td>Bonus</td><td class="text-end">{{ $sym }} {{ number_format((float) $payroll->bonus, 2) }}</td></tr>
                <tr class="text-danger"><td>Salary Advance Recovery Deduction</td><td class="text-end">-{{ $sym }} {{ number_format((float) $payroll->advance_deduction, 2) }}</td></tr>
                <tr class="text-danger"><td>Other Deductions</td><td class="text-end">-{{ $sym }} {{ number_format((float) $payroll->other_deductions, 2) }}</td></tr>
            </tbody>
            <tfoot class="table-light fw-bold fs-6">
                <tr><td>Net Payable Salary</td><td class="text-end text-success">{{ $sym }} {{ number_format((float) $payroll->net_salary, 2) }}</td></tr>
            </tfoot>
        </table>
    </div>
@endsection
