<?php

namespace App\Modules\Delivery\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Delivery\Models\DeliveryAssignment;
use App\Modules\Delivery\Models\DeliveryAttempt;
use App\Modules\Delivery\Services\DeliveryService;
use App\Modules\Identity\Services\AccessScopeService;
use App\Modules\Location\Models\Area;
use App\Modules\Parcel\Models\Parcel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DeliveryController extends Controller
{
    public function __construct(
        private readonly AccessScopeService $scopeService,
        private readonly DeliveryService $deliveryService,
    ) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', DeliveryAssignment::class);
        $user = $request->user();

        $assignments = DeliveryAssignment::query()
            ->accessibleBy($user)
            ->with([
                'parcel:id,tracking_number,receiver_name,receiver_phone,receiver_address,cod_amount,payment_type,current_status,receiver_area_id',
                'parcel.receiverArea:id,name',
                'agent:id,name,phone',
                'branch:id,name,code',
                'proofOfDelivery',
            ])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')->toString()))
            ->when($request->filled('agent_id') && ! $user->hasRole('Delivery Man'), fn ($q) => $q->where('delivery_agent_id', (int) $request->input('agent_id')))
            ->when($request->filled('search'), function ($q) use ($request) {
                $term = '%'.$request->string('search')->toString().'%';
                $q->where(fn ($sub) => $sub
                    ->where('assignment_number', 'like', $term)
                    ->orWhereHas('parcel', fn ($p) => $p->where('tracking_number', 'like', $term)->orWhere('receiver_phone', 'like', $term)->orWhere('receiver_name', 'like', $term)));
            })
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        $agentLoads = $user->hasRole('Delivery Man')
            ? collect()
            : $this->deliveryService->agentLoadSummary(
                $this->scopeService->activeCompanyId($user),
                $user->hasCompanyWideScope() || $user->isSuperAdmin() ? null : $user->accessibleBranchIds(),
            );

        return view('modules.delivery.index', compact('assignments', 'agentLoads'));
    }

    public function assignForm(Request $request): View
    {
        $this->authorize('assign', DeliveryAssignment::class);
        $user = $request->user();

        $companyId = $this->scopeService->activeCompanyId($user) ?? $user->company_id;
        $branchIds = ($user->isSuperAdmin() || $user->hasCompanyWideScope()) ? null : $user->accessibleBranchIds();

        $assignableParcels = Parcel::query()
            ->accessibleBy($user)
            ->whereIn('current_status', [
                'Received at Origin Branch',
                'Received at Destination Hub',
                'Received at Destination Branch',
                'Reattempt Scheduled',
            ])
            ->when($request->filled('area_id'), fn ($q) => $q->where('receiver_area_id', (int) $request->input('area_id')))
            ->with(['originBranch:id,code', 'destinationBranch:id,code', 'receiverArea:id,name'])
            ->latest('id')
            ->limit(100)
            ->get();

        $agentLoads = $this->deliveryService->agentLoadSummary($companyId, $branchIds);
        $areas = Area::query()->where('status', 'active')->orderBy('name')->get(['id', 'name']);

        return view('modules.delivery.assign', compact('assignableParcels', 'agentLoads', 'areas'));
    }

    public function bulkAssign(Request $request): RedirectResponse
    {
        $this->authorize('assign', DeliveryAssignment::class);
        $user = $request->user();

        $validated = $request->validate([
            'delivery_agent_id' => ['required', 'integer', 'exists:users,id'],
            'parcel_ids' => ['required', 'array', 'min:1'],
            'parcel_ids.*' => ['integer', 'exists:parcels,id'],
            'route_name' => ['nullable', 'string', 'max:120'],
            'scheduled_date' => ['required', 'date'],
            'delivery_commission' => ['nullable', 'numeric', 'min:0', 'max:50000'],
        ]);

        $agent = User::query()->findOrFail((int) $validated['delivery_agent_id']);
        if (! $user->canAccessCompany($agent->company_id)) {
            abort(403, 'Unauthorized delivery agent.');
        }

        try {
            $results = $this->deliveryService->bulkAssign($validated['parcel_ids'], $agent, $user, $validated);
        } catch (\DomainException $e) {
            return back()->withErrors(['parcel_ids' => $e->getMessage()]);
        }

        return redirect()->route('deliveries.index')
            ->with('success', count($results)." parcel(s) assigned to {$agent->name}.")
            ->with('delivery_otps_once', $results);
    }

    public function show(Request $request, DeliveryAssignment $delivery): View
    {
        $this->authorize('view', $delivery);
        $delivery->load([
            'parcel.charge',
            'parcel.merchant',
            'parcel.receiverArea',
            'parcel.receiverDistrict',
            'agent',
            'branch',
            'attempts',
            'proofOfDelivery',
            'collections',
        ]);

        $failedReasons = DeliveryAttempt::FAILED_REASONS;
        $idempotencyKey = (string) Str::uuid();
        $agents = $request->user()->can('deliveries.assign')
            ? $this->deliveryService->agentLoadSummary($delivery->company_id)
            : collect();

        return view('modules.delivery.show', compact('delivery', 'failedReasons', 'idempotencyKey', 'agents'));
    }

    public function startOutForDelivery(Request $request, DeliveryAssignment $delivery): RedirectResponse
    {
        $this->authorize('execute', $delivery);

        try {
            $this->deliveryService->markOutForDelivery($delivery, $request->user());
        } catch (\DomainException $e) {
            return back()->withErrors(['delivery' => $e->getMessage()]);
        }

        return back()->with('success', 'Parcel marked Out for Delivery.');
    }

    public function confirm(Request $request, DeliveryAssignment $delivery): RedirectResponse
    {
        $this->authorize('execute', $delivery);

        $validated = $request->validate([
            'outcome' => ['required', Rule::in(['delivered', 'partial_delivered'])],
            'otp' => ['nullable', 'string', 'max:12'],
            'receiver_name' => ['required', 'string', 'max:150'],
            'receiver_relation' => ['nullable', 'string', 'max:80'],
            'collected_amount' => ['nullable', 'numeric', 'min:0'],
            'delivery_commission' => ['nullable', 'numeric', 'min:0'],
            'signature_data' => ['nullable', 'string', 'max:1000000'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'remarks' => ['nullable', 'string', 'max:500'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
        ]);

        if ($request->hasFile('photo')) {
            $validated['photo_path'] = $request->file('photo')->store('deliveries/pod-photos', 'public');
        }

        try {
            $this->deliveryService->confirmDelivery($delivery, $request->user(), $validated);
        } catch (\DomainException $e) {
            return back()->withErrors(['delivery' => $e->getMessage()])->withInput();
        }

        return redirect()->route('deliveries.show', $delivery)
            ->with('success', 'Delivery confirmed and Proof of Delivery recorded.');
    }

    public function fail(Request $request, DeliveryAssignment $delivery): RedirectResponse
    {
        $this->authorize('execute', $delivery);

        $validated = $request->validate([
            'failed_reason' => ['required', Rule::in(DeliveryAttempt::FAILED_REASONS)],
            'next_reattempt_date' => ['nullable', 'date'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'remarks' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $this->deliveryService->markFailed($delivery, $request->user(), $validated);
        } catch (\DomainException $e) {
            return back()->withErrors(['failed_reason' => $e->getMessage()]);
        }

        return back()->with('warning', 'Delivery attempt recorded as failed.');
    }

    public function reattempt(Request $request, DeliveryAssignment $delivery): RedirectResponse
    {
        $this->authorize('execute', $delivery);
        $validated = $request->validate([
            'scheduled_date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $this->deliveryService->scheduleReattempt($delivery, $request->user(), $validated['scheduled_date'], $validated['notes'] ?? null);
        } catch (\DomainException $e) {
            return back()->withErrors(['delivery' => $e->getMessage()]);
        }

        return back()->with('success', 'Delivery reattempt scheduled.');
    }

    public function reassign(Request $request, DeliveryAssignment $delivery): RedirectResponse
    {
        $this->authorize('assign', DeliveryAssignment::class);
        $validated = $request->validate([
            'delivery_agent_id' => ['required', 'integer', 'exists:users,id'],
            'scheduled_date' => ['required', 'date'],
            'route_name' => ['nullable', 'string', 'max:120'],
        ]);

        $agent = User::query()->findOrFail((int) $validated['delivery_agent_id']);

        try {
            $res = $this->deliveryService->assign($delivery->parcel, $agent, $request->user(), $validated);
        } catch (\DomainException $e) {
            return back()->withErrors(['delivery' => $e->getMessage()]);
        }

        return redirect()->route('deliveries.show', $res['assignment'])
            ->with('success', "Parcel reassigned to {$agent->name}.")
            ->with('delivery_otps_once', [[
                'tracking_number' => $delivery->parcel->tracking_number,
                'assignment_number' => $res['assignment']->assignment_number,
                'otp' => $res['otp'],
            ]]);
    }
}
