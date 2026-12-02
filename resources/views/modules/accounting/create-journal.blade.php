@extends('layouts.app')

@section('title', 'New Journal / Voucher Entry')
@section('page_title', 'Post Double-Entry Voucher')
@section('page_subtitle', 'Record balanced Journal, Payment, Receipt, or Contra vouchers directly into the General Ledger.')

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('accounting.index') }}">Accounting</a></li>
    <li class="breadcrumb-item active">New Voucher</li>
@endsection

@section('page_actions')
    <a href="{{ route('accounting.index') }}" class="btn btn-outline-secondary btn-sm">Back to Accounting</a>
@endsection

@section('content')
    <form method="POST" action="{{ route('accounting.journals.store') }}">
        @csrf
        <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">

        <div class="erp-card p-4 mb-4">
            <div class="row g-3 mb-3">
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Voucher Type *</label>
                    <select name="voucher_type" class="form-select form-select-sm" required>
                        <option value="journal">Journal Voucher</option>
                        <option value="payment">Payment Voucher</option>
                        <option value="receipt">Receipt Voucher</option>
                        <option value="contra">Contra (Bank/Cash Transfer)</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Entry Date *</label>
                    <input type="date" name="entry_date" value="{{ old('entry_date', now()->toDateString()) }}" class="form-control form-control-sm" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Branch (Optional)</label>
                    <select name="branch_id" class="form-select form-select-sm">
                        <option value="">Head Office / Consolidated</option>
                        @foreach ($branches as $br)
                            <option value="{{ $br->id }}">{{ $br->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-12">
                    <label class="form-label small fw-semibold">Narration / Description *</label>
                    <input type="text" name="description" class="form-control form-control-sm" placeholder="e.g. Monthly office rent or bank transfer" required>
                </div>
            </div>

            <div class="table-responsive border rounded mb-3">
                <table class="table table-sm align-middle mb-0 small" id="journalLinesTable">
                    <thead class="table-light">
                        <tr><th>Ledger Account *</th><th style="width: 150px;">Debit</th><th style="width: 150px;">Credit</th><th>Line Memo</th><th style="width: 60px;"></th></tr>
                    </thead>
                    <tbody>
                        @for ($i = 0; $i < 2; $i++)
                            <tr class="journal-row">
                                <td>
                                    <select name="lines[{{ $i }}][account_id]" class="form-select form-select-sm" required>
                                        <option value="">-- Select Account --</option>
                                        @foreach ($accounts as $a)
                                            <option value="{{ $a->id }}">{{ $a->code }} - {{ $a->name }}</option>
                                        @endforeach
                                    </select>
                                </td>
                                <td><input type="number" step="0.01" min="0" name="lines[{{ $i }}][debit_amount]" value="0.00" class="form-control form-control-sm debit-input"></td>
                                <td><input type="number" step="0.01" min="0" name="lines[{{ $i }}][credit_amount]" value="0.00" class="form-control form-control-sm credit-input"></td>
                                <td><input type="text" name="lines[{{ $i }}][memo]" class="form-control form-control-sm" placeholder="Line note"></td>
                                <td class="text-center"><button type="button" class="btn btn-sm btn-outline-danger py-0 px-2 remove-row">&times;</button></td>
                            </tr>
                        @endfor
                    </tbody>
                    <tfoot class="table-light fw-bold">
                        <tr>
                            <td class="text-end">Totals:</td>
                            <td id="totalDebitCell">0.00</td>
                            <td id="totalCreditCell">0.00</td>
                            <td colspan="2" id="balanceStatusCell"><span class="badge text-bg-warning">Enter equal Debit &amp; Credit</span></td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <div class="d-flex justify-content-between align-items-center">
                <button type="button" id="addLineBtn" class="btn btn-sm btn-outline-secondary">+ Add Line</button>
                <button type="submit" class="btn btn-sm btn-primary px-4">Post Balanced Voucher</button>
            </div>
        </div>
    </form>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const tbody = document.querySelector('#journalLinesTable tbody');
    const addBtn = document.getElementById('addLineBtn');
    let lineIdx = 2;

    const recalc = () => {
        let dr = 0, cr = 0;
        tbody.querySelectorAll('.debit-input').forEach(el => dr += parseFloat(el.value || '0') || 0);
        tbody.querySelectorAll('.credit-input').forEach(el => cr += parseFloat(el.value || '0') || 0);
        document.getElementById('totalDebitCell').textContent = dr.toFixed(2);
        document.getElementById('totalCreditCell').textContent = cr.toFixed(2);
        const balanced = dr > 0 && Math.abs(dr - cr) < 0.005;
        document.getElementById('balanceStatusCell').innerHTML = balanced
            ? '<span class="badge text-bg-success">Balanced</span>'
            : '<span class="badge text-bg-danger">Unbalanced (Diff: ' + (dr - cr).toFixed(2) + ')</span>';
    };

    addBtn?.addEventListener('click', () => {
        const firstRow = tbody.querySelector('.journal-row');
        const clone = firstRow.cloneNode(true);
        clone.querySelectorAll('select, input').forEach(el => {
            el.name = el.name.replace(/lines\[\d+\]/, `lines[${lineIdx}]`);
            if (el.tagName === 'SELECT') el.selectedIndex = 0;
            else if (el.type === 'number') el.value = '0.00';
            else el.value = '';
        });
        tbody.appendChild(clone);
        lineIdx++;
        recalc();
    });

    tbody.addEventListener('click', (e) => {
        if (e.target.classList.contains('remove-row') && tbody.querySelectorAll('.journal-row').length > 2) {
            e.target.closest('tr').remove();
            recalc();
        }
    });
    tbody.addEventListener('input', recalc);
});
</script>
@endpush
