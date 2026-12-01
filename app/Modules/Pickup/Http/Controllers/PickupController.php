<?php

namespace App\Modules\Pickup\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Services\AccessScopeService;
use App\Modules\Merchant\Models\Merchant;
use App\Modules\Organization\Models\Branch;
use App\Modules\Parcel\Models\Parcel;
use App\Modules\Pickup\Models\PickupRequest;
use App\Modules\Pickup\Services\PickupService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PickupController extends Controller
{
    public function __construct(
        private readonly AccessScopeService $scopeService,
        private readonly PickupService $pickupService,
    ) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', PickupRequest::class);
        $user = $request->user();

        $pickups = PickupRequest::query()
            ->accessibleBy($user)
            ->with(['merchant:id,business_name,merchant_code', 'branch:id,name,code', 'activeAssignment.agent:id,name'])
            ->withCount('parcels')
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')->toString()))
            ->when($request->filled('search'), function ($q) use ($request) {
                $term = '%'.$request->string('search')->toString().'%';
                $q->where(fn ($sub) => $sub->where('request_number', 'like', $term)->orWhere('contact_phone', 'like', $term)->orWhere('pickup_area', 'like', $term));
            })
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return view('modules.pickup.index', compact('pickups'));
    }

    public function create(Request $request): View
    {
        $this->authorize('create', PickupRequest::class);
        $user = $request->user();

        $activeMerchant = $user->hasRole('Merchant') ? $user->merchant : null;
        if ($user->hasRole('Merchant') && ! $activeMerchant) {
            abort(403, 'No merchant profile linked to your account.');
        }

        $merchants = $activeMerchant
            ? collect([$activeMerchant->load('addresses')])
            : Merchant::query()->accessibleBy($user)->where('status', 'active')->with('addresses')->orderBy('business_name')->get();

        $bookableParcels = Parcel::query()
            ->accessibleBy($user)
            ->whereIn('current_status', ['Booking Created', 'Pickup Requested'])
            ->latest('id')
            ->limit(50)
            ->get();

        return view('modules.pickup.create', [
            'merchants' => $merchants,
            'activeMerchant' => $activeMerchant,
            'branches' => $this->scopeService->accessibleBranches($user),
            'bookableParcels' => $bookableParcels,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', PickupRequest::class);
        $user = $request->user();

        $validated = $request->validate([
            'merchant_id' => ['nullable', 'integer', 'exists:merchants,id'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'pickup_address' => ['required', 'string', 'max:1000'],
            'pickup_area' => ['nullable', 'string', 'max:120'],
            'pickup_route' => ['nullable', 'string', 'max:120'],
            'contact_name' => ['required', 'string', 'max:150'],
            'contact_phone' => ['required', 'string', 'max:30'],
            'scheduled_date' => ['required', 'date'],
            'scheduled_time_slot' => ['nullable', 'string', 'max:60'],
            'estimated_parcel_count' => ['required', 'integer', 'min:1', 'max:5000'],
            'parcel_ids' => ['nullable', 'array'],
            'parcel_ids.*' => ['integer', 'exists:parcels,id'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        if ($user->hasRole('Merchant')) {
            $merchant = $user->merchant;
            if (! $merchant || $merchant->status !== 'active') {
                abort(403, 'Active merchant account required.');
            }
            $validated['branch_id'] = $merchant->assigned_branch_id ?? Branch::query()->where('company_id', $merchant->company_id)->value('id');
        } else {
            $merchant = Merchant::query()->accessibleBy($user)->findOrFail((int) ($validated['merchant_id'] ?? 0));
            $validated['branch_id'] = $validated['branch_id'] ?? $merchant->assigned_branch_id ?? $this->scopeService->activeBranchId($user);
        }

        $pickup = $this->pickupService->createRequest($validated, $merchant, $user);

        return redirect()->route('pickups.show', $pickup)
            ->with('success', "Pickup request {$pickup->request_number} submitted.");
    }

    public function show(Request $request, PickupRequest $pickup): View
    {
        $this->authorize('view', $pickup);
        $pickup->load([
            'merchant',
            'branch',
            'requester',
            'approver',
            'assignments.agent',
            'histories.actor',
            'parcels.charge',
        ]);

        $agents = User::query()
            ->role('Pickup Agent')
            ->where('company_id', $pickup->company_id)
            ->where('status', 'active')
            ->orderBy('name')
            ->get(['id', 'name', 'phone', 'primary_branch_id']);

        $eligibleParcels = Parcel::query()
            ->where('merchant_id', $pickup->merchant_id)
            ->whereIn('current_status', ['Booking Created', 'Pickup Requested', 'Pickup Assigned'])
            ->latest('id')
            ->limit(40)
            ->get();

        return view('modules.pickup.show', compact('pickup', 'agents', 'eligibleParcels'));
    }

    public function approve(Request $request, PickupRequest $pickup): RedirectResponse
    {
        $this->authorize('approve', $pickup);

        try {
            $this->pickupService->approve($pickup, $request->user());
        } catch (\DomainException $e) {
            return back()->withErrors(['pickup' => $e->getMessage()]);
        }

        return back()->with('success', 'Pickup request approved.');
    }

    public function reject(Request $request, PickupRequest $pickup): RedirectResponse
    {
        $this->authorize('reject', $pickup);
        $validated = $request->validate(['rejection_reason' => ['required', 'string', 'max:255']]);

        try {
            $this->pickupService->reject($pickup, $request->user(), $validated['rejection_reason']);
        } catch (\DomainException $e) {
            return back()->withErrors(['pickup' => $e->getMessage()]);
        }

        return back()->with('success', 'Pickup request rejected.');
    }

    public function assign(Request $request, PickupRequest $pickup): RedirectResponse
    {
        $this->authorize('assign', $pickup);
        $validated = $request->validate([
            'pickup_agent_id' => ['required', 'integer', 'exists:users,id'],
            'route_name' => ['nullable', 'string', 'max:120'],
        ]);

        $agent = User::query()->where('company_id', $pickup->company_id)->findOrFail((int) $validated['pickup_agent_id']);

        try {
            $plainOtp = $this->pickupService->assignAgent($pickup, $agent, $request->user(), $validated['route_name'] ?? null);
        } catch (\DomainException $e) {
            return back()->withErrors(['pickup' => $e->getMessage()]);
        }

        return back()
            ->with('success', "Pickup assigned to {$agent->name}.")
            ->with('pickup_otp_once', $plainOtp);
    }

    public function complete(Request $request, PickupRequest $pickup): RedirectResponse
    {
        $this->authorize('collect', $pickup);
        $validated = $request->validate([
            'otp' => ['nullable', 'string', 'max:12'],
            'actual_parcel_count' => ['required', 'integer', 'min:1', 'max:5000'],
            'verified_weight_kg' => ['required', 'numeric', 'min:0.1', 'max:50000'],
            'pickup_commission' => ['nullable', 'numeric', 'min:0', 'max:50000'],
            'parcel_ids' => ['nullable', 'array'],
            'parcel_ids.*' => ['integer', 'exists:parcels,id'],
            'pickup_photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072'],
            'merchant_signature' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        if ($request->hasFile('pickup_photo')) {
            $validated['pickup_photo_path'] = $request->file('pickup_photo')->store('pickups/photos', 'public');
        }
        if ($request->hasFile('merchant_signature')) {
            $validated['merchant_signature_path'] = $request->file('merchant_signature')->store('pickups/signatures', 'public');
        }

        try {
            $this->pickupService->completePickup($pickup, $request->user(), $validated);
        } catch (\DomainException $e) {
            return back()->withErrors(['otp' => $e->getMessage()]);
        }

        return back()->with('success', 'Pickup completed and parcel count/weight verified.');
    }

    public function fail(Request $request, PickupRequest $pickup): RedirectResponse
    {
        $this->authorize('collect', $pickup);
        $validated = $request->validate(['failure_reason' => ['required', 'string', 'max:255']]);

        $this->pickupService->markFailed($pickup, $request->user(), $validated['failure_reason']);

        return back()->with('warning', 'Pickup marked as failed.');
    }

    public function receiveAtBranch(Request $request, PickupRequest $pickup): RedirectResponse
    {
        $this->authorize('view', $pickup);
        if (! $request->user()->can('pickups.receive') && ! $request->user()->can('parcels.receive')) {
            abort(403);
        }

        try {
            $this->pickupService->receiveAtOriginBranch($pickup, $request->user());
        } catch (\DomainException $e) {
            return back()->withErrors(['pickup' => $e->getMessage()]);
        }

        return back()->with('success', 'Collected parcels verified and received at origin branch.');
    }
}
