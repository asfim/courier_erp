@extends('layouts.app')

@section('title', 'Voucher '.$journalEntry->entry_number)
@section('page_title', 'Voucher '.$journalEntry->entry_number)
@section('page_subtitle', (\App\Modules\Accounting\Models\JournalEntry::VOUCHER_TYPES[$journalEntry->voucher_type] ?? $journalEntry->voucher_type).' • '.optional($journalEntry->entry_date)->format('d M Y'))

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('accounting.index') }}">Accounting</a></li>
    <li class="breadcrumb-item active">{{ $journalEntry->entry_number }}</li>
@endsection

@section('page_actions')
    <a href="{{ route('accounting.index') }}" class="btn btn-outline-secondary btn-sm">Back to Accounting</a>
    <button type="button" onclick="window.print()" class="btn btn-outline-primary btn-sm d-print-none"><i class="bi bi-printer me-1"></i>Print Voucher</button>
@endsection

@section('content')
    @php $sym = config('erp.currency_symbol', '৳'); @endphp

    <div class="row g-4">
        <div class="col-lg-8">
            <div class="erp-card p-4">
                <div class="d-flex justify-content-between align-items-start border-bottom pb-3 mb-3">
                    <div>
                        <div class="fw-bold fs-5 font-monospace">{{ $journalEntry->entry_number }}</div>
                        <div class="small text-muted">{{ $journalEntry->description }}</div>
                    </div>
                    <span class="badge {{ $journalEntry->status === 'posted' ? 'text-bg-success' : 'text-bg-warning' }} fs-6">{{ ucfirst($journalEntry->status) }}</span>
                </div>

                <table class="table table-sm table-bordered small mb-3">
                    <thead class="table-light"><tr><th>Account</th><th>Line Memo</th><th class="text-end">Debit</th><th class="text-end">Credit</th></tr></thead>
                    <tbody>
                        @foreach ($journalEntry->lines as $line)
                            <tr>
                                <td><span class="font-monospace fw-semibold">{{ $line->account?->code }}</span> &ndash; {{ $line->account?->name }}</td>
                                <td class="text-muted">{{ $line->memo ?: '—' }}</td>
                                <td class="text-end">{{ (float) $line->debit_amount > 0 ? $sym.' '.number_format((float) $line->debit_amount, 2) : '—' }}</td>
                                <td class="text-end">{{ (float) $line->credit_amount > 0 ? $sym.' '.number_format((float) $line->credit_amount, 2) : '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot class="table-light fw-bold">
                        <tr>
                            <td colspan="2" class="text-end">Total</td>
                            <td class="text-end">{{ $sym }} {{ number_format((float) $journalEntry->total_debit, 2) }}</td>
                            <td class="text-end">{{ $sym }} {{ number_format((float) $journalEntry->total_credit, 2) }}</td>
                        </tr>
                    </tfoot>
                </table>

                <div class="small text-muted">
                    Posted by {{ $journalEntry->creator?->name ?? 'System' }} on {{ optional($journalEntry->posted_at)->format('d M Y, h:i A') }}
                    @if ($journalEntry->reversal_reason)
                        <div class="text-danger mt-1"><strong>Reversal Note:</strong> {{ $journalEntry->reversal_reason }}</div>
                    @endif
                </div>
            </div>
        </div>

        <div class="col-lg-4 d-print-none">
            @if ($journalEntry->status === 'posted')
                @can('reverse', $journalEntry)
                    <div class="erp-card p-4 border-warning">
                        <h6 class="fw-bold text-warning-emphasis mb-2">Create Reversal Voucher</h6>
                        <p class="small text-muted mb-3">Posted entries are immutable. Reversing creates an equal opposite contra journal without deleting history.</p>
                        <form method="POST" action="{{ route('accounting.journals.reverse', $journalEntry) }}">
                            @csrf
                            <div class="mb-2">
                                <label class="form-label small fw-semibold">Reversal Date</label>
                                <input type="date" name="reversal_date" value="{{ now()->toDateString() }}" class="form-control form-control-sm">
                            </div>
                            <div class="mb-3">
                                <label class="form-label small fw-semibold">Audit Reason *</label>
                                <input type="text" name="reason" class="form-control form-control-sm" placeholder="Explain correction" required>
                            </div>
                            <button type="submit" class="btn btn-sm btn-outline-warning w-100">Post Reversal Entry</button>
                        </form>
                    </div>
                @endcan
            @endif
        </div>
    </div>
@endsection
