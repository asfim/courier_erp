<?php

namespace App\Modules\Hub\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Hub\Models\Bag;
use App\Modules\Hub\Models\Hub;
use App\Modules\Hub\Services\HubTransferService;
use App\Modules\Identity\Services\AccessScopeService;
use App\Modules\Parcel\Models\Parcel;
use App\Modules\Parcel\Services\BarcodeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BagController extends Controller
{
    public function __construct(
        private readonly AccessScopeService $scopeService,
        private readonly HubTransferService $transferService,
        private readonly BarcodeService $barcodes,
    ) {}

    public function index(Request $request): View
    {
        $this->authorize('hubs.view');
        $user = $request->user();

        $bags = Bag::query()
            ->with(['originHub:id,name', 'originBranch:id,name', 'destinationHub:id,name', 'destinationBranch:id,name'])
            ->when(! $user->isSuperAdmin(), fn ($q) => $q->where('company_id', $user->company_id ?? -1))
            ->latest('id')
            ->paginate(15);

        $hubs = Hub::query()->accessibleBy($user)->where('status', 'active')->orderBy('name')->get();
        $branches = $this->scopeService->accessibleBranches($user);

        return view('modules.hub.bags.index', compact('bags', 'hubs', 'branches'));
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('hubs.create');
        $user = $request->user();

        $validated = $request->validate([
            'company_id' => ['nullable', 'integer', 'exists:companies,id'],
            'origin_hub_id' => ['nullable', 'integer', 'exists:hubs,id'],
            'origin_branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'destination_hub_id' => ['nullable', 'integer', 'exists:hubs,id'],
            'destination_branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'seal_number' => ['nullable', 'string', 'max:60'],
        ]);

        $validated['company_id'] = $user->isSuperAdmin()
            ? ($validated['company_id'] ?? $this->scopeService->activeCompanyId($user) ?? $user->company_id)
            : $user->company_id;

        $bag = $this->transferService->createBag($validated, $user);

        return redirect()->route('bags.show', $bag)->with('success', "Bag {$bag->bag_number} created.");
    }

    public function show(Request $request, Bag $bag): View
    {
        $this->authorize('hubs.view');
        $bag->load(['originHub', 'originBranch', 'destinationHub', 'destinationBranch', 'parcels']);

        $eligibleParcels = Parcel::query()
            ->where('company_id', $bag->company_id)
            ->whereIn('current_status', ['Received at Origin Branch', 'Received at Hub', 'Sorting in Progress', 'Sorting Completed', 'Received at Destination Hub'])
            ->latest('id')
            ->limit(40)
            ->get();

        $barcodeSvg = $this->barcodes->code128Svg($bag->bag_number, 1.8, 44);
        $qrSvg = $this->barcodes->qrSvg($bag->bag_number, 3);

        return view('modules.hub.bags.show', compact('bag', 'eligibleParcels', 'barcodeSvg', 'qrSvg'));
    }

    public function addParcel(Request $request, Bag $bag): RedirectResponse
    {
        $this->authorize('hubs.edit');
        $validated = $request->validate(['tracking_number' => ['required', 'string', 'max:40']]);

        $parcel = Parcel::query()
            ->where('company_id', $bag->company_id)
            ->where('tracking_number', strtoupper(trim($validated['tracking_number'])))
            ->first();

        if (! $parcel) {
            return back()->withErrors(['tracking_number' => 'Parcel not found in this company.']);
        }

        try {
            $this->transferService->addParcelToBag($bag, $parcel, $request->user());
        } catch (\DomainException $e) {
            return back()->withErrors(['tracking_number' => $e->getMessage()]);
        }

        return back()->with('success', "Parcel {$parcel->tracking_number} added to bag {$bag->bag_number}.");
    }

    public function seal(Bag $bag): RedirectResponse
    {
        $this->authorize('hubs.edit');

        try {
            $this->transferService->sealBag($bag);
        } catch (\DomainException $e) {
            return back()->withErrors(['bag' => $e->getMessage()]);
        }

        return back()->with('success', "Bag {$bag->bag_number} sealed.");
    }
}
