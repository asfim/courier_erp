<?php

namespace App\Modules\ReturnExchange\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Parcel\Models\Parcel;
use App\Modules\ReturnExchange\Models\ExchangeOrder;
use App\Modules\ReturnExchange\Models\ReturnRequest;
use App\Modules\ReturnExchange\Services\ReturnExchangeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ReturnExchangeController extends Controller
{
    public function __construct(
        private readonly ReturnExchangeService $service,
    ) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', ReturnRequest::class);

        $user = $request->user();
        $status = $request->string('status')->toString();
        $search = trim($request->string('search')->toString());

        $baseReturns = ReturnRequest::query()->accessibleBy($user);

        $returns = (clone $baseReturns)
            ->with(['parcel', 'merchant', 'branch', 'assignedAgent'])
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(function ($sub) use ($search): void {
                    $sub->where('return_number', 'like', "%{$search}%")
                        ->orWhereHas('parcel', fn ($pq) => $pq->where('tracking_number', 'like', "%{$search}%"));
                });
            })
            ->latest('id')
            ->paginate(15, ['*'], 'ret_page')
            ->withQueryString();

        $exchanges = ExchangeOrder::query()
            ->accessibleBy($user)
            ->with(['originalParcel', 'replacementParcel', 'merchant'])
            ->latest('id')
            ->paginate(15, ['*'], 'exc_page')
            ->withQueryString();

        $stats = [
            'requested' => (clone $baseReturns)->where('status', 'requested')->count(),
            'in_transit' => (clone $baseReturns)->where('status', 'in_transit')->count(),
            'returned_to_branch' => (clone $baseReturns)->where('status', 'returned_to_branch')->count(),
            'returned_to_merchant' => (clone $baseReturns)->where('status', 'returned_to_merchant')->count(),
            'exchanges_open' => ExchangeOrder::query()->accessibleBy($user)->whereIn('status', ['requested', 'approved', 'replacement_booked'])->count(),
        ];

        return view('modules.returns.index', compact('returns', 'exchanges', 'stats', 'status', 'search'));
    }

    public function create(Request $request): View
    {
        $this->authorize('create', ReturnRequest::class);

        $user = $request->user();
        $selectedParcel = null;
        if ($request->filled('parcel_id')) {
            $candidate = Parcel::query()->with(['merchant', 'charge'])->findOrFail((int) $request->input('parcel_id'));
            $this->authorize('view', $candidate);
            $selectedParcel = $candidate;
        }

        $eligibleParcels = Parcel::query()
            ->accessibleBy($user)
            ->whereIn('current_status', ReturnExchangeService::RETURNABLE_PARCEL_STATUSES)
            ->with(['merchant:id,business_name', 'customer:id,name'])
            ->latest('id')
            ->limit(100)
            ->get();

        return view('modules.returns.create', compact('eligibleParcels', 'selectedParcel'));
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', ReturnRequest::class);

        $validated = $request->validate([
            'parcel_id' => ['required', 'integer', 'exists:parcels,id'],
            'return_type' => ['required', Rule::in(array_keys(ReturnRequest::TYPES))],
            'reason_code' => ['required', Rule::in(array_keys(ReturnRequest::REASONS))],
            'reason_details' => ['nullable', 'string', 'max:1000'],
            'pickup_address' => ['nullable', 'string', 'max:1000'],
            'return_charge' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
            'items' => ['nullable', 'array', 'max:20'],
            'items.*.item_name' => ['nullable', 'string', 'max:180'],
            'items.*.quantity_returned' => ['nullable', 'integer', 'min:1'],
            'items.*.condition_status' => ['nullable', 'in:good,damaged,opened,missing_parts'],
        ]);

        $parcel = Parcel::query()->findOrFail((int) $validated['parcel_id']);
        $this->authorize('view', $parcel);

        try {
            $returnRequest = $this->service->requestReturn($parcel, $request->user(), $validated);
        } catch (\DomainException $e) {
            return back()->withErrors(['return' => $e->getMessage()])->withInput();
        }

        return redirect()
            ->route('returns.show', $returnRequest)
            ->with('status', "Return request {$returnRequest->return_number} submitted for {$parcel->tracking_number}.");
    }

    public function show(Request $request, ReturnRequest $returnRequest): View
    {
        $this->authorize('view', $returnRequest);

        $returnRequest->load([
            'company',
            'branch',
            'parcel.charge',
            'merchant',
            'customer',
            'requester',
            'approver',
            'assignedAgent',
            'merchantConfirmer',
            'items',
        ]);

        $agents = User::query()
            ->role(['Delivery Man', 'Pickup Agent'])
            ->where('company_id', $returnRequest->company_id)
            ->where('status', 'active')
            ->orderBy('name')
            ->get(['id', 'name', 'primary_branch_id']);

        return view('modules.returns.show', compact('returnRequest', 'agents'));
    }

    public function approve(Request $request, ReturnRequest $returnRequest): RedirectResponse
    {
        $this->authorize('approve', $returnRequest);

        $validated = $request->validate([
            'assigned_agent_id' => ['nullable', 'integer', 'exists:users,id'],
            'return_charge' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $updated = $this->service->approveReturn($returnRequest, $request->user(), $validated);
        } catch (\DomainException $e) {
            return back()->withErrors(['return' => $e->getMessage()]);
        }

        return back()->with('status', "Approved return {$updated->return_number}.");
    }

    public function reject(Request $request, ReturnRequest $returnRequest): RedirectResponse
    {
        $this->authorize('reject', $returnRequest);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        try {
            $updated = $this->service->rejectReturn($returnRequest, $request->user(), $validated['reason']);
        } catch (\DomainException $e) {
            return back()->withErrors(['return' => $e->getMessage()]);
        }

        return back()->with('status', "Rejected return {$updated->return_number}.");
    }

    public function dispatch(Request $request, ReturnRequest $returnRequest): RedirectResponse
    {
        $this->authorize('dispatch', $returnRequest);

        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $updated = $this->service->dispatchReturn($returnRequest, $request->user(), $validated['notes'] ?? null);
        } catch (\DomainException $e) {
            return back()->withErrors(['return' => $e->getMessage()]);
        }

        return back()->with('status', "Return {$updated->return_number} marked Return in Transit.");
    }

    public function receiveAtBranch(Request $request, ReturnRequest $returnRequest): RedirectResponse
    {
        $this->authorize('receive', $returnRequest);

        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $updated = $this->service->receiveAtBranch($returnRequest, $request->user(), $validated['notes'] ?? null);
        } catch (\DomainException $e) {
            return back()->withErrors(['return' => $e->getMessage()]);
        }

        return back()->with('status', "Return {$updated->return_number} received at branch.");
    }

    public function complete(Request $request, ReturnRequest $returnRequest): RedirectResponse
    {
        $this->authorize('receive', $returnRequest);

        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $updated = $this->service->completeReturnToMerchant($returnRequest, $request->user(), $validated['notes'] ?? null);
        } catch (\DomainException $e) {
            return back()->withErrors(['return' => $e->getMessage()]);
        }

        return back()->with('status', "Completed return {$updated->return_number} to merchant.");
    }

    public function storeExchange(Request $request): RedirectResponse
    {
        $this->authorize('create', ExchangeOrder::class);

        $validated = $request->validate([
            'original_parcel_id' => ['required', 'integer', 'exists:parcels,id'],
            'exchange_reason' => ['required', 'string', 'max:255'],
            'replacement_description' => ['required', 'string', 'max:255'],
            'replacement_weight_kg' => ['nullable', 'numeric', 'min:0.1', 'max:5000'],
            'cod_difference_amount' => ['nullable', 'numeric', 'min:0'],
            'exchange_charge' => ['nullable', 'numeric', 'min:0'],
            'create_return_request' => ['nullable', 'boolean'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $parcel = Parcel::query()->findOrFail((int) $validated['original_parcel_id']);
        $this->authorize('view', $parcel);

        try {
            $exchange = $this->service->requestExchange($parcel, $request->user(), $validated);
        } catch (\DomainException $e) {
            return back()->withErrors(['exchange' => $e->getMessage()])->withInput();
        }

        return redirect()
            ->route('returns.exchanges.show', $exchange)
            ->with('status', "Exchange order {$exchange->exchange_number} created.");
    }

    public function showExchange(ExchangeOrder $exchangeOrder): View
    {
        $this->authorize('view', $exchangeOrder);

        $exchangeOrder->load([
            'company',
            'merchant',
            'customer',
            'returnRequest',
            'originalParcel.charge',
            'replacementParcel.charge',
            'creator',
            'approver',
        ]);

        return view('modules.returns.exchange-show', compact('exchangeOrder'));
    }

    public function approveExchange(Request $request, ExchangeOrder $exchangeOrder): RedirectResponse
    {
        $this->authorize('approve', $exchangeOrder);

        $validated = $request->validate([
            'cod_difference_amount' => ['nullable', 'numeric', 'min:0'],
            'exchange_charge' => ['nullable', 'numeric', 'min:0'],
        ]);

        try {
            $updated = $this->service->approveAndCreateReplacement($exchangeOrder, $request->user(), $validated);
        } catch (\DomainException $e) {
            return back()->withErrors(['exchange' => $e->getMessage()]);
        }

        return back()->with('status', "Exchange {$updated->exchange_number} approved and replacement parcel {$updated->replacementParcel?->tracking_number} booked.");
    }

    public function rejectExchange(Request $request, ExchangeOrder $exchangeOrder): RedirectResponse
    {
        $this->authorize('reject', $exchangeOrder);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        try {
            $updated = $this->service->rejectExchange($exchangeOrder, $request->user(), $validated['reason']);
        } catch (\DomainException $e) {
            return back()->withErrors(['exchange' => $e->getMessage()]);
        }

        return back()->with('status', "Exchange {$updated->exchange_number} rejected.");
    }

    public function completeExchange(Request $request, ExchangeOrder $exchangeOrder): RedirectResponse
    {
        $this->authorize('complete', $exchangeOrder);

        try {
            $updated = $this->service->completeExchange($exchangeOrder, $request->user());
        } catch (\DomainException $e) {
            return back()->withErrors(['exchange' => $e->getMessage()]);
        }

        return back()->with('status', "Exchange {$updated->exchange_number} marked completed.");
    }
}
