@extends('layouts.app')

@section('title', 'GL '.$account->code.' - '.$account->name)
@section('page_title', '['.$account->code.'] '.$account->name)
@section('page_subtitle', ($account->group?->name ?? 'GL Account').' • Normal Balance: '.strtoupper($account->normal_balance))

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('accounting.index') }}">Accounting</a></li>
    <li class="breadcrumb-item active">{{ $account->code }}</li>
@endsection

@section('page_actions')
    <a href="{{ route('accounting.index') }}" class="btn btn-outline-secondary btn-sm">Back to Accounting</a>
@endsection

@section('content')
    @php $sym = config('erp.currency_symbol', '৳'); @endphp

    <div class="erp-card overflow-hidden">
        <div class="table-responsive">
            <table class="table table-sm table-hover align-middle mb-0 small">
                <thead class="table-light">
                    <tr><th>Date</th><th>Entry #</th><th>Description / Memo</th><th class="text-end">Debit</th><th class="text-end">Credit</th></tr>
                </thead>
                <tbody>
                    @forelse ($lines as $line)
                        <tr>
                            <td>{{ optional($line->journalEntry?->entry_date)->format('d M Y') }}</td>
                            <td class="font-monospace">
                                @if ($line->journalEntry)
                                    <a href="{{ route('accounting.journals.show', $line->journalEntry) }}" class="text-decoration-none fw-semibold">{{ $line->journalEntry->entry_number }}</a>
                                @endif
                            </td>
                            <td>
                                <div>{{ $line->journalEntry?->description }}</div>
                                @if ($line->memo) <div class="text-muted">{{ $line->memo }}</div> @endif
                            </td>
                            <td class="text-end">{{ (float) $line->debit_amount > 0 ? $sym.' '.number_format((float) $line->debit_amount, 2) : '—' }}</td>
                            <td class="text-end">{{ (float) $line->credit_amount > 0 ? $sym.' '.number_format((float) $line->credit_amount, 2) : '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center py-4 text-muted">No posted entries on this account yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($lines->hasPages())
            <div class="p-3 border-top">{{ $lines->links() }}</div>
        @endif
    </div>
@endsection
