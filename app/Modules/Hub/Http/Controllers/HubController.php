<?php

namespace App\Modules\Hub\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Hub\Models\Hub;
use App\Modules\Hub\Models\HubReceipt;
use App\Modules\Hub\Models\TransferItem;
use App\Modules\Identity\Services\AccessScopeService;
use App\Modules\Parcel\Models\Parcel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class HubController extends Controller
{
    public function __construct(
        private readonly AccessScopeService $scopeService,
    ) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Hub::class);
        $user = $request->user();

        $hubs = Hub::query()
            ->accessibleBy($user)
            ->with(['company:id,name', 'branch:id,name,code', 'manager:id,name'])
            ->withCount('currentParcels')
            ->when($request->filled('hub_type'), fn ($q) => $q->where('hub_type', $request->string('hub_type')->toString()))
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return view('modules.hub.index', compact('hubs'));
    }

    public function create(Request $request): View
    {
        $this->authorize('create', Hub::class);
        $user = $request->user();

        return view('modules.hub.create', [
            'companies' => $this->scopeService->accessibleCompanies($user),
            'branches' => $this->scopeService->accessibleBranches($user),
            'managers' => User::query()->where('company_id', $user->company_id)->where('status', 'active')->orderBy('name')->get(['id', 'name', 'email']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', Hub::class);
        $user = $request->user();

        $validated = $request->validate([
            'company_id' => ['required', 'integer', 'exists:companies,id'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'manager_id' => ['nullable', 'integer', 'exists:users,id'],
            'name' => ['required', 'string', 'max:160'],
            'code' => ['required', 'string', 'max:32', 'alpha_dash'],
            'hub_type' => ['required', Rule::in(array_keys(Hub::TYPES))],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:150'],
            'address' => ['nullable', 'string', 'max:1000'],
            'division' => ['nullable', 'string', 'max:80'],
            'district' => ['nullable', 'string', 'max:80'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ]);

        if (! $user->canAccessCompany((int) $validated['company_id'])) {
            abort(403);
        }

        $hub = Hub::create($validated);

        return redirect()->route('hubs.show', $hub)->with('success', "Hub {$hub->name} created.");
    }

    public function show(Hub $hub): View
    {
        $this->authorize('view', $hub);
        $hub->load(['company', 'branch', 'manager', 'staff.roles']);

        $stockParcels = Parcel::query()
            ->where('current_hub_id', $hub->id)
            ->with(['originBranch:id,name,code', 'destinationBranch:id,name,code'])
            ->latest('updated_at')
            ->paginate(15);

        $recentReceipts = HubReceipt::query()
            ->where('hub_id', $hub->id)
            ->with(['parcel:id,tracking_number', 'receiver:id,name'])
            ->latest('received_at')
            ->limit(10)
            ->get();

        $candidateStaff = User::query()
            ->where('company_id', $hub->company_id)
            ->where('status', 'active')
            ->orderBy('name')
            ->get(['id', 'name', 'email']);

        return view('modules.hub.show', compact('hub', 'stockParcels', 'recentReceipts', 'candidateStaff'));
    }

    public function edit(Request $request, Hub $hub): View
    {
        $this->authorize('update', $hub);

        return view('modules.hub.edit', [
            'hub' => $hub,
            'branches' => $this->scopeService->accessibleBranches($request->user(), $hub->company_id),
            'managers' => User::query()->where('company_id', $hub->company_id)->where('status', 'active')->orderBy('name')->get(['id', 'name', 'email']),
        ]);
    }

    public function update(Request $request, Hub $hub): RedirectResponse
    {
        $this->authorize('update', $hub);

        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'manager_id' => ['nullable', 'integer', 'exists:users,id'],
            'name' => ['required', 'string', 'max:160'],
            'code' => ['required', 'string', 'max:32', 'alpha_dash'],
            'hub_type' => ['required', Rule::in(array_keys(Hub::TYPES))],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:150'],
            'address' => ['nullable', 'string', 'max:1000'],
            'division' => ['nullable', 'string', 'max:80'],
            'district' => ['nullable', 'string', 'max:80'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ]);

        $hub->update($validated);

        return redirect()->route('hubs.show', $hub)->with('success', 'Hub updated.');
    }

    public function assignStaff(Request $request, Hub $hub): RedirectResponse
    {
        $this->authorize('update', $hub);
        $validated = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'role_title' => ['nullable', 'string', 'max:80'],
        ]);

        $hub->staff()->syncWithoutDetaching([
            $validated['user_id'] => [
                'role_title' => $validated['role_title'] ?? 'Sorting Operator',
                'assigned_by' => $request->user()->id,
            ],
        ]);

        return back()->with('success', 'Hub staff assigned.');
    }

    public function discrepancyReport(Request $request): View
    {
        $this->authorize('viewAny', Hub::class);
        $user = $request->user();

        $discrepancies = TransferItem::query()
            ->whereIn('receive_status', ['missing', 'damaged'])
            ->whereHas('transfer', fn ($t) => $t->accessibleBy($user))
            ->with(['transfer.fromBranch:id,name', 'transfer.toBranch:id,name', 'transfer.fromHub:id,name', 'transfer.toHub:id,name', 'parcel:id,tracking_number,cod_amount', 'receiver:id,name'])
            ->latest('received_at')
            ->paginate(20);

        return view('modules.hub.discrepancies', compact('discrepancies'));
    }
}
