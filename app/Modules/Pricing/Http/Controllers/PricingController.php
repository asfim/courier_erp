<?php

namespace App\Modules\Pricing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Services\AccessScopeService;
use App\Modules\Location\Models\DeliveryZone;
use App\Modules\Merchant\Models\Merchant;
use App\Modules\Organization\Models\Branch;
use App\Modules\Parcel\Models\Parcel;
use App\Modules\Pricing\Models\MerchantPricing;
use App\Modules\Pricing\Models\PricingRule;
use App\Modules\Pricing\Models\PromoCode;
use App\Modules\Pricing\Services\DynamicPricingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PricingController extends Controller
{
    public function __construct(
        private readonly AccessScopeService $scopeService,
        private readonly DynamicPricingService $pricingService,
    ) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', PricingRule::class);
        $user = $request->user();

        $rules = PricingRule::query()
            ->accessibleBy($user)
            ->with(['company:id,name', 'branch:id,name', 'deliveryZone:id,name,zone_type'])
            ->orderByDesc('priority')
            ->latest('id')
            ->get();

        $merchantPricings = MerchantPricing::query()
            ->accessibleBy($user)
            ->with(['merchant:id,business_name,merchant_code', 'company:id,name'])
            ->latest('id')
            ->get();

        $promoCodes = PromoCode::query()
            ->accessibleBy($user)
            ->with(['company:id,name'])
            ->latest('id')
            ->get();

        $companies = $this->scopeService->accessibleCompanies($user);
        $branches = Branch::query()
            ->when(! $user->isSuperAdmin(), fn ($q) => $q->where('company_id', $user->company_id ?? -1))
            ->where('operating_status', 'active')
            ->orderBy('name')
            ->get();
        $zones = DeliveryZone::query()
            ->when(! $user->isSuperAdmin(), fn ($q) => $q->where('company_id', $user->company_id ?? -1))
            ->where('status', 'active')
            ->orderBy('name')
            ->get();
        $merchants = Merchant::query()
            ->accessibleBy($user)
            ->where('status', 'active')
            ->orderBy('business_name')
            ->get(['id', 'company_id', 'business_name', 'merchant_code']);

        return view('modules.pricing.index', compact(
            'rules',
            'merchantPricings',
            'promoCodes',
            'companies',
            'branches',
            'zones',
            'merchants',
        ));
    }

    public function simulate(Request $request): JsonResponse
    {
        $this->authorize('viewAny', PricingRule::class);
        $user = $request->user();

        $merchant = $request->filled('merchant_id')
            ? Merchant::query()->find((int) $request->input('merchant_id'))
            : null;
        if ($merchant && ! $user->isSuperAdmin() && ! $user->canAccessCompany($merchant->company_id)) {
            abort(403);
        }

        $companyId = $merchant?->company_id
            ?? ($request->filled('company_id') && $user->isSuperAdmin() ? (int) $request->input('company_id') : ($this->scopeService->activeCompanyId($user) ?? $user->company_id));

        $result = $this->pricingService->calculate(
            array_merge($request->all(), ['company_id' => $companyId]),
            $merchant,
        );

        return response()->json($result);
    }

    public function storeRule(Request $request): RedirectResponse
    {
        $this->authorize('create', PricingRule::class);
        $user = $request->user();

        $validated = $request->validate([
            'company_id' => ['nullable', 'integer', 'exists:companies,id'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'delivery_zone_id' => ['nullable', 'integer', 'exists:delivery_zones,id'],
            'zone_type' => ['nullable', 'in:inside_city,sub_city,outside_city,remote,nationwide'],
            'name' => ['required', 'string', 'max:140'],
            'code' => ['nullable', 'string', 'max:40'],
            'booking_type' => ['nullable', Rule::in(array_keys(Parcel::BOOKING_TYPES))],
            'parcel_category' => ['nullable', Rule::in(array_keys(Parcel::CATEGORIES))],
            'min_weight_kg' => ['required', 'numeric', 'min:0'],
            'max_weight_kg' => ['nullable', 'numeric', 'gte:min_weight_kg'],
            'base_weight_kg' => ['required', 'numeric', 'min:1'],
            'base_charge' => ['required', 'numeric', 'min:0'],
            'extra_kg_charge' => ['required', 'numeric', 'min:0'],
            'cod_charge_percent' => ['nullable', 'numeric', 'min:0', 'max:50'],
            'fragile_charge' => ['nullable', 'numeric', 'min:0'],
            'express_charge' => ['nullable', 'numeric', 'min:0'],
            'packaging_charge' => ['nullable', 'numeric', 'min:0'],
            'insurance_percent' => ['nullable', 'numeric', 'min:0', 'max:50'],
            'remote_charge' => ['nullable', 'numeric', 'min:0'],
            'priority' => ['required', 'integer', 'min:1', 'max:10000'],
            'effective_from' => ['nullable', 'date'],
            'effective_to' => ['nullable', 'date', 'after_or_equal:effective_from'],
        ]);

        $companyId = $user->isSuperAdmin()
            ? (! empty($validated['company_id']) ? (int) $validated['company_id'] : null)
            : (int) ($user->company_id ?? -1);

        if (! $user->isSuperAdmin() && ! $user->canAccessCompany($companyId)) {
            abort(403);
        }

        if (! empty($validated['branch_id']) && $companyId) {
            $branch = Branch::query()->findOrFail((int) $validated['branch_id']);
            if ((int) $branch->company_id !== $companyId) {
                return back()->withErrors(['branch_id' => 'Selected branch does not belong to the chosen company.'])->withInput();
            }
        }

        $rule = PricingRule::create([
            'company_id' => $companyId,
            'branch_id' => $validated['branch_id'] ?? null,
            'delivery_zone_id' => $validated['delivery_zone_id'] ?? null,
            'zone_type' => $validated['zone_type'] ?? null,
            'name' => $validated['name'],
            'code' => $validated['code'] ?? null,
            'booking_type' => $validated['booking_type'] ?? null,
            'parcel_category' => $validated['parcel_category'] ?? null,
            'min_weight_kg' => $validated['min_weight_kg'],
            'max_weight_kg' => $validated['max_weight_kg'] ?? null,
            'base_weight_kg' => $validated['base_weight_kg'],
            'base_charge' => $validated['base_charge'],
            'extra_kg_charge' => $validated['extra_kg_charge'],
            'cod_charge_percent' => $validated['cod_charge_percent'] ?? null,
            'fragile_charge' => $validated['fragile_charge'] ?? '0.00',
            'express_charge' => $validated['express_charge'] ?? '0.00',
            'packaging_charge' => $validated['packaging_charge'] ?? '0.00',
            'insurance_percent' => $validated['insurance_percent'] ?? '0.00',
            'remote_charge' => $validated['remote_charge'] ?? '0.00',
            'priority' => $validated['priority'],
            'effective_from' => $validated['effective_from'] ?? null,
            'effective_to' => $validated['effective_to'] ?? null,
            'is_active' => true,
            'created_by' => $user->id,
        ]);

        return back()->with('status', "Created pricing rule [{$rule->name}] (priority {$rule->priority}).");
    }

    public function updateRule(Request $request, PricingRule $pricingRule): RedirectResponse
    {
        $this->authorize('update', $pricingRule);

        $validated = $request->validate([
            'base_charge' => ['nullable', 'numeric', 'min:0'],
            'extra_kg_charge' => ['nullable', 'numeric', 'min:0'],
            'priority' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'toggle_active' => ['nullable', 'boolean'],
        ]);

        if (! empty($validated['toggle_active'])) {
            $pricingRule->update(['is_active' => ! $pricingRule->is_active]);
        } else {
            $pricingRule->update([
                'base_charge' => $validated['base_charge'] ?? $pricingRule->base_charge,
                'extra_kg_charge' => $validated['extra_kg_charge'] ?? $pricingRule->extra_kg_charge,
                'priority' => $validated['priority'] ?? $pricingRule->priority,
            ]);
        }

        return back()->with('status', "Updated pricing rule [{$pricingRule->name}].");
    }

    public function destroyRule(PricingRule $pricingRule): RedirectResponse
    {
        $this->authorize('delete', $pricingRule);
        $name = $pricingRule->name;
        $pricingRule->delete();

        return back()->with('status', "Deleted pricing rule [{$name}]. Existing parcel snapshots remain unchanged.");
    }

    public function storeMerchantPricing(Request $request): RedirectResponse
    {
        $this->authorize('create', MerchantPricing::class);
        $user = $request->user();

        $validated = $request->validate([
            'merchant_id' => ['required', 'integer', 'exists:merchants,id'],
            'zone_type' => ['nullable', 'in:inside_city,sub_city,outside_city,remote,nationwide'],
            'booking_type' => ['nullable', Rule::in(array_keys(Parcel::BOOKING_TYPES))],
            'parcel_category' => ['nullable', Rule::in(array_keys(Parcel::CATEGORIES))],
            'base_charge' => ['nullable', 'numeric', 'min:0'],
            'extra_kg_charge' => ['nullable', 'numeric', 'min:0'],
            'cod_charge_percent' => ['nullable', 'numeric', 'min:0', 'max:50'],
            'fragile_charge' => ['nullable', 'numeric', 'min:0'],
            'express_charge' => ['nullable', 'numeric', 'min:0'],
            'remote_charge' => ['nullable', 'numeric', 'min:0'],
            'discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'effective_from' => ['nullable', 'date'],
            'effective_to' => ['nullable', 'date', 'after_or_equal:effective_from'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $merchant = Merchant::query()->findOrFail((int) $validated['merchant_id']);
        if (! $user->isSuperAdmin() && ! $user->canAccessCompany($merchant->company_id)) {
            abort(403);
        }

        MerchantPricing::create([
            'company_id' => $merchant->company_id,
            'merchant_id' => $merchant->id,
            'zone_type' => $validated['zone_type'] ?? null,
            'booking_type' => $validated['booking_type'] ?? null,
            'parcel_category' => $validated['parcel_category'] ?? null,
            'base_charge' => $validated['base_charge'] ?? null,
            'extra_kg_charge' => $validated['extra_kg_charge'] ?? null,
            'cod_charge_percent' => $validated['cod_charge_percent'] ?? null,
            'fragile_charge' => $validated['fragile_charge'] ?? null,
            'express_charge' => $validated['express_charge'] ?? null,
            'remote_charge' => $validated['remote_charge'] ?? null,
            'discount_percent' => $validated['discount_percent'] ?? '0.00',
            'effective_from' => $validated['effective_from'] ?? null,
            'effective_to' => $validated['effective_to'] ?? null,
            'is_active' => true,
            'notes' => $validated['notes'] ?? null,
            'created_by' => $user->id,
        ]);

        return back()->with('status', "Saved contract pricing override for {$merchant->business_name}.");
    }

    public function destroyMerchantPricing(MerchantPricing $merchantPricing): RedirectResponse
    {
        $this->authorize('delete', $merchantPricing);
        $merchantPricing->delete();

        return back()->with('status', 'Removed merchant pricing override.');
    }

    public function storePromo(Request $request): RedirectResponse
    {
        $this->authorize('create', PromoCode::class);
        $user = $request->user();

        $companyId = $user->isSuperAdmin()
            ? (int) ($request->input('company_id') ?: ($this->scopeService->activeCompanyId($user) ?? 1))
            : (int) ($user->company_id ?? -1);

        if (! $user->isSuperAdmin() && ! $user->canAccessCompany($companyId)) {
            abort(403);
        }

        $normalizedCode = strtoupper(trim((string) $request->input('code')));
        $request->merge(['code' => $normalizedCode]);

        $validated = $request->validate([
            'code' => [
                'required',
                'string',
                'max:40',
                'alpha_dash',
                Rule::unique('promo_codes', 'code')->where('company_id', $companyId),
            ],
            'title' => ['required', 'string', 'max:140'],
            'discount_type' => ['required', 'in:fixed,percentage'],
            'discount_value' => ['required', 'numeric', 'min:0.01'],
            'max_discount_amount' => ['nullable', 'numeric', 'min:0'],
            'min_order_charge' => ['nullable', 'numeric', 'min:0'],
            'applicable_booking_type' => ['nullable', Rule::in(array_keys(Parcel::BOOKING_TYPES))],
            'usage_limit' => ['nullable', 'integer', 'min:1'],
            'valid_from' => ['nullable', 'date'],
            'valid_to' => ['nullable', 'date', 'after_or_equal:valid_from'],
        ]);

        if ($validated['discount_type'] === 'percentage' && (float) $validated['discount_value'] > 100) {
            return back()->withErrors(['discount_value' => 'Percentage promo discount cannot exceed 100%.'])->withInput();
        }

        $promo = PromoCode::create([
            'company_id' => $companyId,
            'code' => $validated['code'],
            'title' => $validated['title'],
            'discount_type' => $validated['discount_type'],
            'discount_value' => $validated['discount_value'],
            'max_discount_amount' => $validated['max_discount_amount'] ?? null,
            'min_order_charge' => $validated['min_order_charge'] ?? '0.00',
            'applicable_booking_type' => $validated['applicable_booking_type'] ?? null,
            'usage_limit' => $validated['usage_limit'] ?? null,
            'used_count' => 0,
            'valid_from' => $validated['valid_from'] ?? null,
            'valid_to' => $validated['valid_to'] ?? null,
            'is_active' => true,
            'created_by' => $user->id,
        ]);

        return back()->with('status', "Created promo code {$promo->code}.");
    }

    public function togglePromo(PromoCode $promoCode): RedirectResponse
    {
        $this->authorize('update', $promoCode);
        $promoCode->update(['is_active' => ! $promoCode->is_active]);

        return back()->with('status', "Promo {$promoCode->code} is now ".($promoCode->is_active ? 'active' : 'paused').'.');
    }

    public function destroyPromo(PromoCode $promoCode): RedirectResponse
    {
        $this->authorize('delete', $promoCode);
        $code = $promoCode->code;
        $promoCode->delete();

        return back()->with('status', "Deleted promo code {$code}.");
    }
}
