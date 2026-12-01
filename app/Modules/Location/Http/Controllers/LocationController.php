<?php

namespace App\Modules\Location\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Services\AccessScopeService;
use App\Modules\Location\Models\Area;
use App\Modules\Location\Models\DeliveryZone;
use App\Modules\Location\Models\District;
use App\Modules\Location\Models\Division;
use App\Modules\Location\Models\Upazila;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class LocationController extends Controller
{
    public function __construct(
        private readonly AccessScopeService $scopeService,
    ) {}

    public function index(Request $request): View
    {
        $this->authorize('locations.view');
        $user = $request->user();

        $divisions = Division::query()->withCount('districts')->orderBy('name')->get();
        $districts = District::query()->with('division:id,name')->withCount('upazilas')->orderBy('name')->get();
        $upazilas = Upazila::query()->with('district.division')->orderBy('name')->get();

        $zones = DeliveryZone::query()
            ->with(['company:id,name', 'defaultBranch:id,name'])
            ->when(! $user->isSuperAdmin(), fn ($q) => $q->where(fn ($sub) => $sub->whereNull('company_id')->orWhere('company_id', $user->company_id)))
            ->withCount('areas')
            ->orderBy('name')
            ->get();

        $areas = Area::query()
            ->with(['upazila.district.division', 'deliveryZone:id,name,zone_type', 'branch:id,name'])
            ->when($request->filled('district_id'), fn ($q) => $q->whereHas('upazila', fn ($u) => $u->where('district_id', (int) $request->input('district_id'))))
            ->when($request->filled('search'), function ($q) use ($request) {
                $term = '%'.$request->string('search')->toString().'%';
                $q->where(fn ($sub) => $sub->where('name', 'like', $term)->orWhere('postal_code', 'like', $term));
            })
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        return view('modules.location.index', [
            'divisions' => $divisions,
            'districts' => $districts,
            'upazilas' => $upazilas,
            'zones' => $zones,
            'areas' => $areas,
            'companies' => $this->scopeService->accessibleCompanies($user),
            'branches' => $this->scopeService->accessibleBranches($user),
        ]);
    }

    public function storeZone(Request $request): RedirectResponse
    {
        $this->authorize('locations.create');
        $user = $request->user();

        $validated = $request->validate([
            'company_id' => ['nullable', 'integer', 'exists:companies,id'],
            'name' => ['required', 'string', 'max:120'],
            'code' => ['required', 'string', 'max:32', 'alpha_dash'],
            'zone_type' => ['required', Rule::in(array_keys(DeliveryZone::TYPES))],
            'default_branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'base_charge_1kg' => ['required', 'numeric', 'min:0', 'max:100000'],
            'extra_kg_charge' => ['required', 'numeric', 'min:0', 'max:50000'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ]);

        $companyId = $user->isSuperAdmin() ? ($validated['company_id'] ?? $user->company_id) : $user->company_id;
        $validated['company_id'] = $companyId;

        DeliveryZone::create($validated);

        return back()->with('success', 'Delivery zone created successfully.');
    }

    public function storeArea(Request $request): RedirectResponse
    {
        $this->authorize('locations.create');

        $validated = $request->validate([
            'upazila_id' => ['required', 'integer', 'exists:upazilas,id'],
            'delivery_zone_id' => ['nullable', 'integer', 'exists:delivery_zones,id'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'name' => ['required', 'string', 'max:140'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'is_remote' => ['nullable', 'boolean'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ]);

        $validated['is_remote'] = $request->boolean('is_remote');
        Area::create($validated);

        return back()->with('success', 'Delivery area added successfully.');
    }

    public function destroyZone(DeliveryZone $zone): RedirectResponse
    {
        $this->authorize('locations.delete');
        $zone->delete();

        return back()->with('success', 'Delivery zone archived.');
    }

    public function districts(Division $division): JsonResponse
    {
        return response()->json(
            $division->districts()->where('status', 'active')->orderBy('name')->get(['id', 'name'])
        );
    }

    public function upazilas(District $district): JsonResponse
    {
        return response()->json(
            $district->upazilas()->where('status', 'active')->orderBy('name')->get(['id', 'name'])
        );
    }

    public function areas(Upazila $upazila): JsonResponse
    {
        return response()->json(
            $upazila->areas()
                ->with('deliveryZone:id,name,zone_type')
                ->where('status', 'active')
                ->orderBy('name')
                ->get(['id', 'name', 'postal_code', 'delivery_zone_id', 'branch_id', 'is_remote'])
        );
    }
}
