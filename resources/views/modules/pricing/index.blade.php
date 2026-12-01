@extends('layouts.app')

@section('title', 'Dynamic Pricing & Charge Engine')
@section('page_title', 'Dynamic Pricing & Charge Engine')
@section('page_subtitle', 'Configure zone/weight slabs, express/fragile/packaging/insurance surcharges, merchant overrides, and promo codes.')

@section('breadcrumbs')
    <li class="breadcrumb-item active">Pricing Engine</li>
@endsection

@section('content')
    @php $sym = config('erp.currency_symbol', '৳'); @endphp

    {{-- Live Rate Simulator --}}
    <div class="erp-card p-4 mb-4">
        <h6 class="fw-bold text-primary mb-3"><i class="bi bi-calculator me-2"></i>Live Pricing Simulator</h6>
        <div class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label small fw-semibold mb-1">Merchant (Optional)</label>
                <select id="simMerchant" class="form-select form-select-sm">
                    <option value="">Standard / Walk-in</option>
                    @foreach ($merchants as $m)
                        <option value="{{ $m->id }}">{{ $m->business_name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold mb-1">Zone Area</label>
                <select id="simZone" class="form-select form-select-sm">
                    <option value="inside_city">Inside City (Default)</option>
                    <option value="outside_city">Outside City</option>
                    <option value="remote">Remote</option>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold mb-1">Booking Type</label>
                <select id="simBookingType" class="form-select form-select-sm">
                    @foreach (\App\Modules\Parcel\Models\Parcel::BOOKING_TYPES as $k => $lbl)
                        <option value="{{ $k }}">{{ $lbl }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-1">
                <label class="form-label small fw-semibold mb-1">Weight</label>
                <input type="number" step="0.1" min="0.1" id="simWeight" value="1.5" class="form-control form-control-sm">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold mb-1">COD Amount</label>
                <input type="number" step="0.01" min="0" id="simCod" value="1500" class="form-control form-control-sm">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold mb-1">Promo Code</label>
                <input type="text" id="simPromo" class="form-control form-control-sm text-uppercase" placeholder="Optional">
            </div>
        </div>
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-3 pt-2 border-top small">
            <div class="d-flex gap-3">
                <div class="form-check"><input class="form-check-input" type="checkbox" id="simFragile"><label class="form-check-label" for="simFragile">Fragile</label></div>
                <div class="form-check"><input class="form-check-input" type="checkbox" id="simPackaging"><label class="form-check-label" for="simPackaging">Packaging</label></div>
            </div>
            <div class="d-flex align-items-center gap-3">
                <span id="simOutput" class="text-muted">Click Simulate to preview exact charge snapshot</span>
                <button type="button" id="btnSimulate" class="btn btn-sm btn-primary px-3">Simulate Rate</button>
            </div>
        </div>
    </div>

    <ul class="nav nav-tabs mb-3" role="tablist">
        <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tabRules" type="button">Rate Rules &amp; Slabs ({{ $rules->count() }})</button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabMerchants" type="button">Merchant Contract Overrides ({{ $merchantPricings->count() }})</button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabPromos" type="button">Promo Codes ({{ $promoCodes->count() }})</button></li>
    </ul>

    <div class="tab-content">
        {{-- Tab 1: Pricing Rules --}}
        <div class="tab-pane fade show active" id="tabRules">
            @can('create', \App\Modules\Pricing\Models\PricingRule::class)
                <div class="erp-card p-4 mb-4">
                    <h6 class="fw-bold mb-3">Create Dynamic Rate Rule / Weight Slab</h6>
                    <form method="POST" action="{{ route('pricing.rules.store') }}" class="row g-2">
                        @csrf
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold mb-1">Rule Name *</label>
                            <input type="text" name="name" class="form-control form-control-sm" placeholder="Outside City Express 1-3kg" required>
                        </div>
                        @if ($companies->count() > 1)
                            <div class="col-md-2">
                                <label class="form-label small fw-semibold mb-1">Company</label>
                                <select name="company_id" class="form-select form-select-sm">
                                    <option value="">Global (All)</option>
                                    @foreach ($companies as $comp)
                                        <option value="{{ $comp->id }}">{{ $comp->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @endif
                        <div class="col-6 col-md-2">
                            <label class="form-label small fw-semibold mb-1">Zone Type</label>
                            <select name="zone_type" class="form-select form-select-sm">
                                <option value="">Any Zone</option>
                                <option value="inside_city">Inside City</option>
                                <option value="sub_city">Sub City</option>
                                <option value="outside_city">Outside City</option>
                                <option value="remote">Remote</option>
                                <option value="nationwide">Nationwide</option>
                            </select>
                        </div>
                        <div class="col-6 col-md-2">
                            <label class="form-label small fw-semibold mb-1">Booking Type</label>
                            <select name="booking_type" class="form-select form-select-sm">
                                <option value="">Any Booking Type</option>
                                @foreach (\App\Modules\Parcel\Models\Parcel::BOOKING_TYPES as $k => $lbl)
                                    <option value="{{ $k }}">{{ $lbl }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-6 col-md-2">
                            <label class="form-label small fw-semibold mb-1">Category</label>
                            <select name="parcel_category" class="form-select form-select-sm">
                                <option value="">Any Category</option>
                                @foreach (\App\Modules\Parcel\Models\Parcel::CATEGORIES as $k => $lbl)
                                    <option value="{{ $k }}">{{ $lbl }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-6 col-md-1">
                            <label class="form-label small fw-semibold mb-1">Priority *</label>
                            <input type="number" name="priority" value="100" min="1" class="form-control form-control-sm" required>
                        </div>

                        <div class="col-6 col-md-2">
                            <label class="form-label small fw-semibold mb-1">Min KG *</label>
                            <input type="number" step="0.1" name="min_weight_kg" value="0" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-6 col-md-2">
                            <label class="form-label small fw-semibold mb-1">Max KG</label>
                            <input type="number" step="0.1" name="max_weight_kg" class="form-control form-control-sm" placeholder="Unlimited">
                        </div>
                        <div class="col-6 col-md-2">
                            <label class="form-label small fw-semibold mb-1">Base KG Included *</label>
                            <input type="number" step="0.5" min="1" name="base_weight_kg" value="1" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-6 col-md-2">
                            <label class="form-label small fw-semibold mb-1">Base Charge ({{ $sym }}) *</label>
                            <input type="number" step="0.01" min="0" name="base_charge" value="80.00" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-6 col-md-2">
                            <label class="form-label small fw-semibold mb-1">Extra KG ({{ $sym }}) *</label>
                            <input type="number" step="0.01" min="0" name="extra_kg_charge" value="20.00" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-6 col-md-2">
                            <label class="form-label small fw-semibold mb-1">COD % (Optional)</label>
                            <input type="number" step="0.01" min="0" name="cod_charge_percent" class="form-control form-control-sm" placeholder="e.g. 1.00">
                        </div>

                        <div class="col-6 col-md-2">
                            <label class="form-label small fw-semibold mb-1">Fragile Fee</label>
                            <input type="number" step="0.01" min="0" name="fragile_charge" value="20.00" class="form-control form-control-sm">
                        </div>
                        <div class="col-6 col-md-2">
                            <label class="form-label small fw-semibold mb-1">Express Fee</label>
                            <input type="number" step="0.01" min="0" name="express_charge" value="0.00" class="form-control form-control-sm">
                        </div>
                        <div class="col-6 col-md-2">
                            <label class="form-label small fw-semibold mb-1">Packaging Fee</label>
                            <input type="number" step="0.01" min="0" name="packaging_charge" value="15.00" class="form-control form-control-sm">
                        </div>
                        <div class="col-6 col-md-2">
                            <label class="form-label small fw-semibold mb-1">Insurance %</label>
                            <input type="number" step="0.01" min="0" name="insurance_percent" value="1.00" class="form-control form-control-sm">
                        </div>
                        <div class="col-6 col-md-2">
                            <label class="form-label small fw-semibold mb-1">Effective From</label>
                            <input type="date" name="effective_from" class="form-control form-control-sm">
                        </div>
                        <div class="col-6 col-md-2 d-flex align-items-end">
                            <button type="submit" class="btn btn-sm btn-primary w-100">Save Rate Rule</button>
                        </div>
                    </form>
                </div>
            @endcan

            <div class="erp-card overflow-hidden">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 small">
                        <thead class="table-light">
                            <tr>
                                <th>Priority</th>
                                <th>Rule &amp; Scope</th>
                                <th>Weight Slab</th>
                                <th class="text-end">Base / Extra KG</th>
                                <th class="text-end">Surcharges</th>
                                <th>Status</th>
                                <th class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($rules as $r)
                                <tr>
                                    <td><span class="badge text-bg-dark">{{ $r->priority }}</span></td>
                                    <td>
                                        <div class="fw-semibold">{{ $r->name }}</div>
                                        <div class="text-muted">
                                            {{ $r->company?->name ?? 'Global' }} &bull;
                                            {{ $r->zone_type ?: 'Any Zone' }} &bull;
                                            {{ $r->booking_type ?: 'Any Type' }} &bull;
                                            {{ $r->parcel_category ?: 'Any Cat' }}
                                        </div>
                                    </td>
                                    <td>{{ $r->min_weight_kg }} &ndash; {{ $r->max_weight_kg ?? '∞' }} KG <div class="text-muted">Base {{ $r->base_weight_kg }} KG</div></td>
                                    <td class="text-end fw-semibold">{{ $sym }} {{ $r->base_charge }} <div class="text-muted fw-normal">+{{ $r->extra_kg_charge }}/kg</div></td>
                                    <td class="text-end text-muted">
                                        Fragile: {{ $r->fragile_charge }} &bull; Express: {{ $r->express_charge }}
                                        <div>Pack: {{ $r->packaging_charge }} &bull; Ins: {{ $r->insurance_percent }}%</div>
                                    </td>
                                    <td><span class="badge {{ $r->is_active ? 'text-bg-success' : 'text-bg-secondary' }}">{{ $r->is_active ? 'Active' : 'Paused' }}</span></td>
                                    <td class="text-end">
                                        @can('update', $r)
                                            <form method="POST" action="{{ route('pricing.rules.update', $r) }}" class="d-inline">
                                                @csrf @method('PUT')
                                                <input type="hidden" name="toggle_active" value="1">
                                                <button type="submit" class="btn btn-sm btn-outline-secondary">{{ $r->is_active ? 'Pause' : 'Enable' }}</button>
                                            </form>
                                        @endcan
                                        @can('delete', $r)
                                            <form method="POST" action="{{ route('pricing.rules.destroy', $r) }}" class="d-inline" onsubmit="return confirm('Delete this rule? Existing parcel snapshots remain frozen.')">
                                                @csrf @method('DELETE')
                                                <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
                                            </form>
                                        @endcan
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="text-center py-4 text-muted">No dynamic rate rules configured yet. Default zone pricing applies.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        {{-- Tab 2: Merchant Contract Overrides --}}
        <div class="tab-pane fade" id="tabMerchants">
            @can('create', \App\Modules\Pricing\Models\MerchantPricing::class)
                <div class="erp-card p-4 mb-4">
                    <h6 class="fw-bold mb-3">Assign Merchant Contract Pricing Override</h6>
                    <form method="POST" action="{{ route('pricing.merchants.store') }}" class="row g-2 align-items-end">
                        @csrf
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold mb-1">Merchant *</label>
                            <select name="merchant_id" class="form-select form-select-sm" required>
                                @foreach ($merchants as $m)
                                    <option value="{{ $m->id }}">{{ $m->business_name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-6 col-md-2">
                            <label class="form-label small fw-semibold mb-1">Zone Type</label>
                            <select name="zone_type" class="form-select form-select-sm">
                                <option value="">All Zones</option>
                                <option value="inside_city">Inside City</option>
                                <option value="outside_city">Outside City</option>
                                <option value="remote">Remote</option>
                            </select>
                        </div>
                        <div class="col-6 col-md-2">
                            <label class="form-label small fw-semibold mb-1">Base Charge ({{ $sym }})</label>
                            <input type="number" step="0.01" min="0" name="base_charge" class="form-control form-control-sm" placeholder="Optional">
                        </div>
                        <div class="col-6 col-md-1">
                            <label class="form-label small fw-semibold mb-1">Extra KG</label>
                            <input type="number" step="0.01" min="0" name="extra_kg_charge" class="form-control form-control-sm">
                        </div>
                        <div class="col-6 col-md-1">
                            <label class="form-label small fw-semibold mb-1">COD %</label>
                            <input type="number" step="0.01" min="0" name="cod_charge_percent" class="form-control form-control-sm">
                        </div>
                        <div class="col-6 col-md-1">
                            <label class="form-label small fw-semibold mb-1">Disc %</label>
                            <input type="number" step="0.01" min="0" max="100" name="discount_percent" value="0" class="form-control form-control-sm">
                        </div>
                        <div class="col-6 col-md-2">
                            <button type="submit" class="btn btn-sm btn-primary w-100">Save Contract Rate</button>
                        </div>
                    </form>
                </div>
            @endcan

            <div class="erp-card overflow-hidden">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 small">
                        <thead class="table-light">
                            <tr><th>Merchant</th><th>Scope</th><th class="text-end">Base / Extra KG</th><th class="text-end">COD %</th><th class="text-end">Discount %</th><th class="text-end">Actions</th></tr>
                        </thead>
                        <tbody>
                            @forelse ($merchantPricings as $mp)
                                <tr>
                                    <td class="fw-semibold">{{ $mp->merchant?->business_name }}</td>
                                    <td>{{ $mp->zone_type ?: 'All Zones' }} &bull; {{ $mp->booking_type ?: 'All Types' }}</td>
                                    <td class="text-end">{{ $mp->base_charge ?? 'Default' }} / {{ $mp->extra_kg_charge ?? 'Default' }}</td>
                                    <td class="text-end">{{ $mp->cod_charge_percent ?? 'Profile' }}%</td>
                                    <td class="text-end text-success">{{ $mp->discount_percent }}%</td>
                                    <td class="text-end">
                                        @can('delete', $mp)
                                            <form method="POST" action="{{ route('pricing.merchants.destroy', $mp) }}" class="d-inline">
                                                @csrf @method('DELETE')
                                                <button type="submit" class="btn btn-sm btn-outline-danger">Remove</button>
                                            </form>
                                        @endcan
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="text-center py-4 text-muted">No merchant contract overrides configured.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        {{-- Tab 3: Promo Codes --}}
        <div class="tab-pane fade" id="tabPromos">
            @can('create', \App\Modules\Pricing\Models\PromoCode::class)
                <div class="erp-card p-4 mb-4">
                    <h6 class="fw-bold mb-3">Create Promotional Discount Code</h6>
                    <form method="POST" action="{{ route('pricing.promos.store') }}" class="row g-2 align-items-end">
                        @csrf
                        <div class="col-6 col-md-2">
                            <label class="form-label small fw-semibold mb-1">Code *</label>
                            <input type="text" name="code" class="form-control form-control-sm text-uppercase" placeholder="LAUNCH20" required>
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label small fw-semibold mb-1">Campaign Title *</label>
                            <input type="text" name="title" class="form-control form-control-sm" placeholder="Launch Campaign" required>
                        </div>
                        <div class="col-6 col-md-2">
                            <label class="form-label small fw-semibold mb-1">Type *</label>
                            <select name="discount_type" class="form-select form-select-sm">
                                <option value="fixed">Fixed ({{ $sym }})</option>
                                <option value="percentage">Percentage (%)</option>
                            </select>
                        </div>
                        <div class="col-6 col-md-1">
                            <label class="form-label small fw-semibold mb-1">Value *</label>
                            <input type="number" step="0.01" min="0.01" name="discount_value" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-6 col-md-2">
                            <label class="form-label small fw-semibold mb-1">Max Cap ({{ $sym }})</label>
                            <input type="number" step="0.01" min="0" name="max_discount_amount" class="form-control form-control-sm" placeholder="Optional">
                        </div>
                        <div class="col-6 col-md-1">
                            <label class="form-label small fw-semibold mb-1">Limit</label>
                            <input type="number" min="1" name="usage_limit" class="form-control form-control-sm" placeholder="∞">
                        </div>
                        <div class="col-md-1">
                            <button type="submit" class="btn btn-sm btn-primary w-100">Create</button>
                        </div>
                    </form>
                </div>
            @endcan

            <div class="erp-card overflow-hidden">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 small">
                        <thead class="table-light">
                            <tr><th>Code</th><th>Campaign</th><th>Discount</th><th>Usage</th><th>Status</th><th class="text-end">Actions</th></tr>
                        </thead>
                        <tbody>
                            @forelse ($promoCodes as $promo)
                                <tr>
                                    <td class="font-monospace fw-bold">{{ $promo->code }}</td>
                                    <td>{{ $promo->title }}</td>
                                    <td>{{ $promo->discount_type === 'percentage' ? $promo->discount_value.'%' : $sym.' '.$promo->discount_value }}</td>
                                    <td>{{ $promo->used_count }} / {{ $promo->usage_limit ?? '∞' }}</td>
                                    <td><span class="badge {{ $promo->is_active ? 'text-bg-success' : 'text-bg-secondary' }}">{{ $promo->is_active ? 'Active' : 'Paused' }}</span></td>
                                    <td class="text-end">
                                        @can('update', $promo)
                                            <form method="POST" action="{{ route('pricing.promos.toggle', $promo) }}" class="d-inline">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-outline-secondary">{{ $promo->is_active ? 'Pause' : 'Enable' }}</button>
                                            </form>
                                        @endcan
                                        @can('delete', $promo)
                                            <form method="POST" action="{{ route('pricing.promos.destroy', $promo) }}" class="d-inline">
                                                @csrf @method('DELETE')
                                                <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
                                            </form>
                                        @endcan
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="text-center py-4 text-muted">No promo codes created yet.</td></tr>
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
document.getElementById('btnSimulate')?.addEventListener('click', async () => {
    const token = document.querySelector('meta[name="csrf-token"]')?.content;
    const zoneChoice = document.getElementById('simZone').value;
    const payload = {
        merchant_id: document.getElementById('simMerchant').value || null,
        booking_type: document.getElementById('simBookingType').value,
        weight_kg: document.getElementById('simWeight').value || 1,
        cod_amount: document.getElementById('simCod').value || 0,
        promo_code: document.getElementById('simPromo').value || '',
        is_fragile: document.getElementById('simFragile').checked ? 1 : 0,
        packaging_required: document.getElementById('simPackaging').checked ? 1 : 0,
        zone_type: zoneChoice,
    };
    const res = await fetch(`{{ route('pricing.simulate') }}`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token, 'Accept': 'application/json' },
        body: JSON.stringify(payload)
    });
    const data = await res.json();
    document.getElementById('simOutput').innerHTML =
        `<strong>Total: ${data.total_charge}</strong> (Del: ${data.delivery_charge}, Extra: ${data.extra_weight_charge}, COD Fee: ${data.cod_charge}, Disc: -${data.discount_amount}) ${data.applied_rule_name ? '&bull; Rule: ' + data.applied_rule_name : ''}`;
});
</script>
@endpush
