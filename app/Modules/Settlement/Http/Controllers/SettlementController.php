<?php

namespace App\Modules\Settlement\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Merchant\Models\Merchant;
use App\Modules\Settlement\Models\MerchantSettlement;
use App\Modules\Settlement\Models\MerchantWalletTransaction;
use App\Modules\Settlement\Services\SettlementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SettlementController extends Controller
{
    public function __construct(
        private readonly SettlementService $settlementService,
    ) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', MerchantSettlement::class);

        $user = $request->user();
        $status = $request->string('status')->toString();
        $merchantId = $request->integer('merchant_id') ?: null;
        $search = trim($request->string('search')->toString());

        $settlements = MerchantSettlement::query()
            ->accessibleBy($user)
            ->with(['merchant', 'branch', 'creator', 'approver'])
            ->withCount(['items', 'payments'])
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->when($merchantId, fn ($q) => $q->where('merchant_id', $merchantId))
            ->when($search !== '', fn ($q) => $q->where('settlement_number', 'like', "%{$search}%"))
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        $myWallet = null;
        $merchantsWithWallets = collect();

        if ($user->hasRole('Merchant') && $user->merchant) {
            $myWallet = $this->settlementService->getOrCreateWallet($user->merchant);
        } else {
            $merchantsWithWallets = Merchant::query()
                ->when(! $user->isSuperAdmin(), fn ($q) => $q->where('company_id', $user->company_id ?? -1))
                ->with(['wallet', 'assignedBranch:id,name'])
                ->orderBy('business_name')
                ->get();
        }

        return view('modules.settlement.index', compact(
            'settlements',
            'merchantsWithWallets',
            'myWallet',
            'status',
            'merchantId',
            'search',
        ));
    }

    public function myWallet(Request $request): View
    {
        $this->authorize('viewAny', MerchantSettlement::class);

        $user = $request->user();
        if (! $user->merchant) {
            abort(403, 'Only merchant user accounts have a personal wallet.');
        }

        return $this->showWallet($user->merchant);
    }

    public function showWallet(Merchant $merchant): View
    {
        $this->authorize('viewWallet', [MerchantSettlement::class, $merchant]);

        $wallet = $this->settlementService->getOrCreateWallet($merchant);
        $transactions = MerchantWalletTransaction::query()
            ->where('merchant_wallet_id', $wallet->id)
            ->with(['parcel:id,tracking_number', 'settlement:id,settlement_number', 'creator:id,name'])
            ->latest('id')
            ->paginate(25);

        $eligibleParcels = $this->settlementService->eligibleParcels($merchant);
        $recentSettlements = MerchantSettlement::query()
            ->where('merchant_id', $merchant->id)
            ->latest('id')
            ->limit(10)
            ->get();

        return view('modules.settlement.wallet', compact(
            'merchant',
            'wallet',
            'transactions',
            'eligibleParcels',
            'recentSettlements',
        ));
    }

    public function create(Request $request): View
    {
        $this->authorize('create', MerchantSettlement::class);

        $user = $request->user();
        $merchants = Merchant::query()
            ->when(! $user->isSuperAdmin(), fn ($q) => $q->where('company_id', $user->company_id ?? -1))
            ->where('status', 'active')
            ->orderBy('business_name')
            ->get();

        $selectedMerchant = null;
        $wallet = null;
        $eligibleParcels = collect();

        $merchantId = $request->integer('merchant_id');
        if ($merchantId) {
            $selectedMerchant = $merchants->firstWhere('id', $merchantId) ?? Merchant::query()->findOrFail($merchantId);
            if (! $user->isSuperAdmin() && (int) $selectedMerchant->company_id !== (int) $user->company_id) {
                abort(403, 'Selected merchant belongs to another company.');
            }
            $wallet = $this->settlementService->getOrCreateWallet($selectedMerchant);
            $eligibleParcels = $this->settlementService->eligibleParcels($selectedMerchant);
        }

        return view('modules.settlement.create', compact('merchants', 'selectedMerchant', 'wallet', 'eligibleParcels'));
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', MerchantSettlement::class);

        $validated = $request->validate([
            'merchant_id' => ['required', 'integer', 'exists:merchants,id'],
            'parcel_ids' => ['required', 'array', 'min:1'],
            'parcel_ids.*' => ['integer'],
            'cycle' => ['nullable', 'in:daily,weekly,biweekly,monthly,manual,on_demand'],
            'period_start' => ['nullable', 'date'],
            'period_end' => ['nullable', 'date', 'after_or_equal:period_start'],
            'payment_method' => ['nullable', 'in:bank_transfer,bkash,nagad,rocket,cash,other'],
            'adjustments' => ['nullable', 'numeric'],
            'notes' => ['nullable', 'string', 'max:500'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
        ]);

        $user = $request->user();
        $merchant = Merchant::query()->findOrFail((int) $validated['merchant_id']);
        if (! $user->isSuperAdmin() && (int) $merchant->company_id !== (int) $user->company_id) {
            abort(403, 'Cannot create settlement for a merchant in another company.');
        }

        try {
            $settlement = $this->settlementService->createSettlement(
                $merchant,
                array_map('intval', $validated['parcel_ids']),
                $user,
                $validated,
            );
        } catch (\DomainException $e) {
            return back()->withErrors(['settlement' => $e->getMessage()])->withInput();
        }

        return redirect()
            ->route('settlements.show', $settlement)
            ->with('status', "Settlement {$settlement->settlement_number} generated and submitted for approval.");
    }

    public function show(MerchantSettlement $settlement): View
    {
        $this->authorize('view', $settlement);

        $settlement->load([
            'company',
            'merchant',
            'branch',
            'creator',
            'approver',
            'payer',
            'items.parcel',
            'payments.payer',
            'payments.verifier',
        ]);

        $wallet = $this->settlementService->getOrCreateWallet($settlement->merchant);

        return view('modules.settlement.show', compact('settlement', 'wallet'));
    }

    public function approve(Request $request, MerchantSettlement $settlement): RedirectResponse
    {
        $this->authorize('approve', $settlement);

        try {
            $updated = $this->settlementService->approve($settlement, $request->user());
        } catch (\DomainException $e) {
            return back()->withErrors(['settlement' => $e->getMessage()]);
        }

        return back()->with('status', "Settlement {$updated->settlement_number} approved for payout.");
    }

    public function reject(Request $request, MerchantSettlement $settlement): RedirectResponse
    {
        $this->authorize('reject', $settlement);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        try {
            $updated = $this->settlementService->reject($settlement, $request->user(), $validated['reason']);
        } catch (\DomainException $e) {
            return back()->withErrors(['settlement' => $e->getMessage()]);
        }

        return back()->with('status', "Settlement {$updated->settlement_number} rejected and reserved wallet funds restored.");
    }

    public function recordPayment(Request $request, MerchantSettlement $settlement): RedirectResponse
    {
        $this->authorize('pay', $settlement);

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'payment_method' => ['required', 'in:bank_transfer,bkash,nagad,rocket,cash,other'],
            'payment_reference' => ['required', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:500'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
        ]);

        try {
            $payment = $this->settlementService->recordPayment($settlement, $request->user(), $validated);
        } catch (\DomainException $e) {
            return back()->withErrors(['settlement' => $e->getMessage()])->withInput();
        }

        return back()->with('status', "Recorded payout {$payment->payment_number} ({$payment->amount}).");
    }

    public function reverse(Request $request, MerchantSettlement $settlement): RedirectResponse
    {
        $this->authorize('reverse', $settlement);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        try {
            $updated = $this->settlementService->reverseSettlement($settlement, $request->user(), $validated['reason']);
        } catch (\DomainException $e) {
            return back()->withErrors(['settlement' => $e->getMessage()]);
        }

        return back()->with('status', "Settlement {$updated->settlement_number} reversed cleanly.");
    }

    public function statement(MerchantSettlement $settlement): View
    {
        $this->authorize('print', $settlement);

        $settlement->load([
            'company',
            'merchant',
            'branch',
            'creator',
            'approver',
            'payer',
            'items.parcel',
            'payments.payer',
        ]);

        return view('modules.settlement.statement', compact('settlement'));
    }
}
