@extends('layouts.app')

@section('title', 'Generate Merchant Settlement')
@section('page_title', 'Generate Merchant Settlement')
@section('page_subtitle', 'Select a merchant and eligible delivered COD parcels to generate an auditable payout batch.')

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('settlements.index') }}">Settlements</a></li>
    <li class="breadcrumb-item active">Generate</li>
@endsection

@section('page_actions')
    <a href="{{ route('settlements.index') }}" class="btn btn-outline-secondary btn-sm">Back to Settlements</a>
@endsection

@section('content')
    @php $sym = config('erp.currency_symbol', '৳'); @endphp

    <div class="erp-card p-4 mb-4">
        <form method="GET" action="{{ route('settlements.create') }}" class="row g-3 align-items-end">
            <div class="col-md-6">
                <label class="form-label small fw-semibold">Select Merchant</label>
                <select name="merchant_id" class="form-select form-select-sm" required>
                    <option value="">-- Choose an active merchant --</option>
                    @foreach ($merchants as $m)
                        <option value="{{ $m->id }}" @selected((int) optional($selectedMerchant)->id === (int) $m->id)>
                            {{ $m->business_name }} ({{ $m->merchant_code }} &bull; {{ ucfirst($m->settlement_cycle) }})
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-sm btn-primary px-4">Load Eligible Parcels</button>
            </div>
        </form>
    </div>

    @if ($selectedMerchant && $wallet)
        <div class="row g-3 mb-4">
            <div class="col-md-4"><div class="kpi-card"><div class="kpi-label">Available Wallet Balance</div><div class="kpi-value mt-1 text-success">{{ $sym }} {{ number_format((float) $wallet->available_balance, 2) }}</div></div></div>
            <div class="col-md-4"><div class="kpi-card"><div class="kpi-label">Pending Settlement</div><div class="kpi-value mt-1 text-warning">{{ $sym }} {{ number_format((float) $wallet->pending_settlement_balance, 2) }}</div></div></div>
            <div class="col-md-4"><div class="kpi-card"><div class="kpi-label">Default Payout Method</div><div class="kpi-value mt-1 fs-5 text-uppercase">{{ $selectedMerchant->mobile_banking_provider !== 'none' ? $selectedMerchant->mobile_banking_provider.' '.$selectedMerchant->mobile_banking_number : ($selectedMerchant->bank_name ?: 'Bank Transfer') }}</div></div></div>
        </div>

        @if ($eligibleParcels->isEmpty())
            <div class="alert alert-info small">
                {{ $selectedMerchant->business_name }} has no unsettled delivered parcels ready for settlement.
            </div>
        @else
            <form method="POST" action="{{ route('settlements.store') }}" id="createSettlementForm">
                @csrf
                <input type="hidden" name="merchant_id" value="{{ $selectedMerchant->id }}">
                <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">

                <div class="row g-4">
                    <div class="col-lg-8">
                        <div class="erp-card overflow-hidden">
                            <div class="p-3 border-bottom d-flex justify-content-between align-items-center">
                                <h6 class="fw-bold mb-0">Eligible Unsettled Parcels ({{ $eligibleParcels->count() }})</h6>
                            </div>
                            <div class="table-responsive">
                                <table class="table table-sm table-hover align-middle mb-0 small">
                                    <thead class="table-light">
                                        <tr>
                                            <th style="width: 36px;"><input type="checkbox" id="selectAllParcels" class="form-check-input" checked></th>
                                            <th>Tracking #</th>
                                            <th>Delivered At</th>
                                            <th class="text-end">COD Collected</th>
                                            <th class="text-end">Delivery Fee</th>
                                            <th class="text-end">COD Fee</th>
                                            <th class="text-end">Net Payable</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($eligibleParcels as $parcel)
                                            @php
                                                $codCollected = (float) ($parcel->deliveryCollections->first()?->collected_amount ?? 0);
                                                $delFee = 0.0;
                                                $codFee = 0.0;
                                                if ($parcel->charge && $parcel->payment_type === 'cod') {
                                                    $c = $parcel->charge;
                                                    $gross = (float) $c->delivery_charge + (float) $c->extra_weight_charge + (float) $c->fragile_charge + (float) $c->express_charge + (float) $c->packaging_charge + (float) $c->insurance_charge + (float) $c->remote_charge;
                                                    $delFee = max(0.0, $gross - (float) $c->discount_amount);
                                                    $codFee = (float) $c->cod_charge;
                                                }
                                                $netItem = $codCollected - $delFee - $codFee;
                                            @endphp
                                            <tr>
                                                <td>
                                                    <input type="checkbox" name="parcel_ids[]" value="{{ $parcel->id }}"
                                                        class="form-check-input parcel-checkbox"
                                                        data-cod="{{ number_format($codCollected, 2, '.', '') }}"
                                                        data-del="{{ number_format($delFee, 2, '.', '') }}"
                                                        data-codfee="{{ number_format($codFee, 2, '.', '') }}"
                                                        checked>
                                                </td>
                                                <td class="font-monospace fw-semibold">{{ $parcel->tracking_number }}</td>
                                                <td>{{ optional($parcel->delivered_at)->format('d M Y, h:i A') ?? '—' }}</td>
                                                <td class="text-end">{{ $sym }} {{ number_format($codCollected, 2) }}</td>
                                                <td class="text-end text-muted">{{ $sym }} {{ number_format($delFee, 2) }}</td>
                                                <td class="text-end text-muted">{{ $sym }} {{ number_format($codFee, 2) }}</td>
                                                <td class="text-end fw-semibold text-success">{{ $sym }} {{ number_format($netItem, 2) }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-4">
                        <div class="erp-card p-4">
                            <h6 class="fw-bold mb-3">Settlement Summary &amp; Terms</h6>
                            <div class="border rounded p-3 bg-light small mb-3">
                                <div class="d-flex justify-content-between mb-1"><span>Gross COD:</span><strong id="sumCod">0.00</strong></div>
                                <div class="d-flex justify-content-between mb-1"><span>Delivery Charges:</span><strong id="sumDel">0.00</strong></div>
                                <div class="d-flex justify-content-between mb-1"><span>COD Service Charges:</span><strong id="sumCodFee">0.00</strong></div>
                                <div class="d-flex justify-content-between border-top pt-2 mt-2 fs-6">
                                    <span class="fw-bold">Estimated Net Payable:</span>
                                    <strong class="text-success" id="sumNet">0.00</strong>
                                </div>
                            </div>

                            <div class="mb-2">
                                <label class="form-label small fw-semibold">Settlement Cycle</label>
                                <select name="cycle" class="form-select form-select-sm">
                                    @foreach (['daily', 'weekly', 'biweekly', 'monthly', 'manual', 'on_demand'] as $c)
                                        <option value="{{ $c }}" @selected($selectedMerchant->settlement_cycle === $c)>{{ ucfirst(str_replace('_', ' ', $c)) }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="row g-2 mb-2">
                                <div class="col-6">
                                    <label class="form-label small fw-semibold">Period Start</label>
                                    <input type="date" name="period_start" class="form-control form-control-sm">
                                </div>
                                <div class="col-6">
                                    <label class="form-label small fw-semibold">Period End</label>
                                    <input type="date" name="period_end" class="form-control form-control-sm">
                                </div>
                            </div>
                            <div class="mb-2">
                                <label class="form-label small fw-semibold">Preferred Payout Method</label>
                                <select name="payment_method" class="form-select form-select-sm">
                                    @foreach (\App\Modules\Settlement\Models\MerchantSettlement::PAYMENT_METHODS as $key => $label)
                                        <option value="{{ $key }}" @selected($selectedMerchant->mobile_banking_provider === $key)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="mb-2">
                                <label class="form-label small fw-semibold">Adjustments ({{ $sym }}, +/-)</label>
                                <input type="number" step="0.01" name="adjustments" id="settlementAdjInput" value="0.00" class="form-control form-control-sm">
                            </div>
                            <div class="mb-3">
                                <label class="form-label small fw-semibold">Notes</label>
                                <textarea name="notes" rows="2" class="form-control form-control-sm" placeholder="Optional payout notes"></textarea>
                            </div>
                            <button type="submit" class="btn btn-primary w-100">Generate Settlement Batch</button>
                        </div>
                    </div>
                </div>
            </form>
        @endif
    @endif
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const selectAll = document.getElementById('selectAllParcels');
    const boxes = document.querySelectorAll('.parcel-checkbox');
    const adjInput = document.getElementById('settlementAdjInput');
    if (boxes.length === 0) return;

    const recalc = () => {
        let cod = 0, del = 0, fee = 0;
        boxes.forEach(cb => {
            if (!cb.checked) return;
            cod += parseFloat(cb.dataset.cod || '0');
            del += parseFloat(cb.dataset.del || '0');
            fee += parseFloat(cb.dataset.codfee || '0');
        });
        const adj = parseFloat(adjInput?.value || '0') || 0;
        const net = cod - del - fee + adj;
        document.getElementById('sumCod').textContent = cod.toFixed(2);
        document.getElementById('sumDel').textContent = del.toFixed(2);
        document.getElementById('sumCodFee').textContent = fee.toFixed(2);
        document.getElementById('sumNet').textContent = net.toFixed(2);
    };

    selectAll?.addEventListener('change', () => {
        boxes.forEach(cb => cb.checked = selectAll.checked);
        recalc();
    });
    boxes.forEach(cb => cb.addEventListener('change', recalc));
    adjInput?.addEventListener('input', recalc);
    recalc();
});
</script>
@endpush
