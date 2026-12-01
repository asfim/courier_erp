<?php

namespace App\Modules\Hub\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Hub\Models\Hub;
use App\Modules\Hub\Models\ParcelTransfer;
use App\Modules\Hub\Services\HubTransferService;
use App\Modules\Identity\Services\AccessScopeService;
use App\Modules\Organization\Models\Branch;
use App\Modules\Parcel\Models\Parcel;
use App\Modules\Parcel\Services\BarcodeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TransferController extends Controller
{
    public function __construct(
        private readonly AccessScopeService $scopeService,
        private readonly HubTransferService $transferService,
        private readonly BarcodeService $barcodes,
    ) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', ParcelTransfer::class);
        $user = $request->user();

        $transfers = ParcelTransfer::query()
            ->accessibleBy($user)
            ->with(['fromBranch:id,name,code', 'fromHub:id,name,code', 'toBranch:id,name,code', 'toHub:id,name,code', 'manifest:id,parcel_transfer_id,manifest_number'])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')->toString()))
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return view('modules.hub.transfers.index', compact('transfers'));
    }

    public function create(Request $request): View
    {
        $this->authorize('create', ParcelTransfer::class);
        $user = $request->user();
        $companyId = $this->scopeService->activeCompanyId($user) ?? $user->company_id;

        $branches = Branch::query()->when($companyId, fn ($q) => $q->where('company_id', $companyId))->where('operating_status', 'active')->orderBy('name')->get();
        $hubs = Hub::query()->when($companyId, fn ($q) => $q->where('company_id', $companyId))->where('status', 'active')->orderBy('name')->get();
        $parcels = Parcel::query()
            ->accessibleBy($user)
            ->whereIn('current_status', ['Received at Origin Branch', 'Received at Hub', 'Sorting in Progress', 'Sorting Completed', 'Received at Destination Hub'])
            ->with(['originBranch:id,code', 'destinationBranch:id,code'])
            ->latest('id')
            ->limit(100)
            ->get();

        return view('modules.hub.transfers.create', compact('branches', 'hubs', 'parcels', 'companyId'));
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', ParcelTransfer::class);
        $user = $request->user();

        $validated = $request->validate([
            'company_id' => ['nullable', 'integer', 'exists:companies,id'],
            'transfer_type' => ['required', Rule::in(array_keys(ParcelTransfer::TYPES))],
            'from_branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'from_hub_id' => ['nullable', 'integer', 'exists:hubs,id'],
            'to_branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'to_hub_id' => ['nullable', 'integer', 'exists:hubs,id'],
            'vehicle_number' => ['nullable', 'string', 'max:60'],
            'driver_name' => ['nullable', 'string', 'max:120'],
            'driver_phone' => ['nullable', 'string', 'max:30'],
            'parcel_ids' => ['required', 'array', 'min:1'],
            'parcel_ids.*' => ['integer', 'exists:parcels,id'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $validated['company_id'] = $user->isSuperAdmin()
            ? ($validated['company_id'] ?? $this->scopeService->activeCompanyId($user) ?? $user->company_id)
            : $user->company_id;

        try {
            $transfer = $this->transferService->createTransfer($validated, $validated['parcel_ids'], $user);
        } catch (\DomainException $e) {
            return back()->withErrors(['parcel_ids' => $e->getMessage()]);
        }

        return redirect()->route('transfers.show', $transfer)
            ->with('success', "Transfer {$transfer->transfer_number} created and awaiting approval.");
    }

    public function show(ParcelTransfer $transfer): View
    {
        $this->authorize('view', $transfer);
        $transfer->load([
            'fromBranch',
            'fromHub',
            'toBranch',
            'toHub',
            'manifest',
            'items.parcel.destinationBranch',
            'requester',
            'approver',
            'dispatcher',
            'receiver',
        ]);

        return view('modules.hub.transfers.show', compact('transfer'));
    }

    public function approve(Request $request, ParcelTransfer $transfer): RedirectResponse
    {
        $this->authorize('approve', $transfer);
        $validated = $request->validate([
            'vehicle_number' => ['nullable', 'string', 'max:60'],
            'driver_name' => ['nullable', 'string', 'max:120'],
            'driver_phone' => ['nullable', 'string', 'max:30'],
        ]);

        try {
            $manifest = $this->transferService->approveAndGenerateManifest($transfer, $request->user(), $validated);
        } catch (\DomainException $e) {
            return back()->withErrors(['transfer' => $e->getMessage()]);
        }

        return back()->with('success', "Transfer approved and Manifest {$manifest->manifest_number} generated.");
    }

    public function dispatch(Request $request, ParcelTransfer $transfer): RedirectResponse
    {
        $this->authorize('dispatch', $transfer);

        try {
            $this->transferService->dispatchTransfer($transfer, $request->user());
        } catch (\DomainException $e) {
            return back()->withErrors(['transfer' => $e->getMessage()]);
        }

        return back()->with('success', "Transfer {$transfer->transfer_number} dispatched.");
    }

    public function receive(Request $request, ParcelTransfer $transfer): RedirectResponse
    {
        $this->authorize('receive', $transfer);

        $validated = $request->validate([
            'verifications' => ['required', 'array', 'min:1'],
            'verifications.*.status' => ['required', Rule::in(['received', 'missing', 'damaged'])],
            'verifications.*.notes' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $this->transferService->verifyAndCompleteReceiving($transfer, $validated['verifications'], $request->user());
        } catch (\DomainException $e) {
            return back()->withErrors(['transfer' => $e->getMessage()]);
        }

        return back()->with('success', 'Destination receiving verification saved.');
    }

    public function manifest(ParcelTransfer $transfer): View
    {
        $this->authorize('view', $transfer);
        $transfer->load(['company', 'fromBranch', 'fromHub', 'toBranch', 'toHub', 'manifest.items', 'manifest.generator']);

        if (! $transfer->manifest) {
            abort(404, 'Manifest has not been generated for this transfer yet.');
        }

        $barcodeSvg = $this->barcodes->code128Svg($transfer->manifest->manifest_number, 1.8, 46);
        $qrSvg = $this->barcodes->qrSvg($transfer->manifest->manifest_number, 4);

        return view('modules.hub.transfers.manifest', compact('transfer', 'barcodeSvg', 'qrSvg'));
    }
}
