<?php

namespace App\Modules\Cod\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Cod\Models\BranchCashDeposit;
use App\Modules\Cod\Models\CodCollection;
use App\Modules\Cod\Services\CodReconciliationService;
use App\Modules\Organization\Models\Branch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CodController extends Controller
{
    public function __construct(
        private readonly CodReconciliationService $codService,
    ) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', CodCollection::class);

        $user = $request->user();
        $baseQuery = CodCollection::query()->accessibleBy($user);

        $status = $request->string('status')->toString();
        $branchId = $request->integer('branch_id') ?: null;
        $search = trim($request->string('search')->toString());

        $query = (clone $baseQuery)
            ->with(['parcel', 'merchant', 'branch', 'agent', 'deposit', 'adjustments.creator'])
            ->when($status !== '', fn ($q) => $q->where('reconciliation_status', $status))
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(function ($sub) use ($search): void {
                    $sub->where('collection_number', 'like', "%{$search}%")
                        ->orWhereHas('parcel', fn ($pq) => $pq->where('tracking_number', 'like', "%{$search}%"));
                });
            })
            ->latest('collected_at');

        $collections = $query->paginate(20)->withQueryString();

        $summary = [
            'total_collected' => (float) (clone $baseQuery)->sum('collected_amount'),
            'pending_deposit' => (float) (clone $baseQuery)->where('reconciliation_status', 'pending_deposit')->sum('collected_amount'),
            'deposited' => (float) (clone $baseQuery)->where('reconciliation_status', 'deposited')->sum('collected_amount'),
            'reconciled' => (float) (clone $baseQuery)->where('reconciliation_status', 'reconciled')->sum('collected_amount'),
            'adjusted_net' => (float) (clone $baseQuery)->sum('adjusted_amount'),
        ];

        $branches = Branch::query()
            ->when(! $user->isSuperAdmin(), fn ($q) => $q->where('company_id', $user->company_id ?? -1))
            ->when(! $user->isSuperAdmin() && ! $user->hasCompanyWideScope(), fn ($q) => $q->whereIn('id', $user->accessibleBranchIds() ?: [-1]))
            ->orderBy('name')
            ->get();

        return view('modules.cod.index', compact('collections', 'summary', 'branches', 'status', 'branchId', 'search'));
    }

    public function deposits(Request $request): View
    {
        $this->authorize('viewAny', BranchCashDeposit::class);

        $user = $request->user();
        $status = $request->string('status')->toString();

        $deposits = BranchCashDeposit::query()
            ->accessibleBy($user)
            ->with(['branch', 'agent', 'verifier'])
            ->withCount('codCollections')
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->latest('submitted_at')
            ->paginate(20)
            ->withQueryString();

        $pendingCollections = Gate::allows('create', BranchCashDeposit::class)
            ? CodCollection::query()
                ->where('delivery_agent_id', $user->id)
                ->where('reconciliation_status', 'pending_deposit')
                ->whereNull('branch_cash_deposit_id')
                ->with(['parcel', 'branch'])
                ->orderBy('collected_at')
                ->get()
            : collect();

        $branches = Branch::query()
            ->when(! $user->isSuperAdmin(), fn ($q) => $q->where('company_id', $user->company_id ?? -1))
            ->where('operating_status', 'active')
            ->orderBy('name')
            ->get();

        return view('modules.cod.deposits', compact('deposits', 'pendingCollections', 'branches', 'status'));
    }

    public function submitDeposit(Request $request): RedirectResponse
    {
        $this->authorize('create', BranchCashDeposit::class);

        $validated = $request->validate([
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'cod_collection_ids' => ['required', 'array', 'min:1'],
            'cod_collection_ids.*' => ['integer'],
            'declared_amount' => ['required', 'numeric', 'min:0.01'],
            'payment_reference' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:500'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
        ]);

        $user = $request->user();
        $branch = Branch::query()->findOrFail((int) $validated['branch_id']);
        if (! $user->isSuperAdmin() && $user->company_id && (int) $branch->company_id !== (int) $user->company_id) {
            abort(403, 'Branch does not belong to your company.');
        }

        try {
            $deposit = $this->codService->submitDeposit(
                $user,
                $branch->id,
                array_map('intval', $validated['cod_collection_ids']),
                (string) $validated['declared_amount'],
                $validated['payment_reference'] ?? null,
                $validated['notes'] ?? null,
                $validated['idempotency_key'] ?? null,
            );
        } catch (\DomainException $e) {
            return back()->withErrors(['cod' => $e->getMessage()])->withInput();
        }

        return redirect()
            ->route('cod.deposits.show', $deposit)
            ->with('status', "Cash deposit {$deposit->deposit_number} submitted for branch verification.");
    }

    public function showDeposit(BranchCashDeposit $deposit): View
    {
        $this->authorize('view', $deposit);

        $deposit->load(['company', 'branch', 'agent', 'receiver', 'verifier', 'codCollections.parcel', 'codCollections.merchant']);

        return view('modules.cod.show-deposit', compact('deposit'));
    }

    public function verifyDeposit(Request $request, BranchCashDeposit $deposit): RedirectResponse
    {
        $validated = $request->validate([
            'decision' => ['required', 'in:approve,reject'],
            'verified_amount' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $approved = $validated['decision'] === 'approve';
        $this->authorize($approved ? 'verify' : 'reject', $deposit);

        if ($approved && ($validated['verified_amount'] === null || $validated['verified_amount'] === '')) {
            return back()->withErrors(['verified_amount' => 'Verified cash amount is required to approve a deposit.'])->withInput();
        }

        try {
            $verifiedAmount = $approved
                ? (string) $validated['verified_amount']
                : (string) $deposit->declared_amount;

            $updated = $this->codService->verifyDeposit(
                $deposit,
                $request->user(),
                $verifiedAmount,
                $approved,
                $validated['notes'] ?? null,
            );
        } catch (\DomainException $e) {
            return back()->withErrors(['cod' => $e->getMessage()])->withInput();
        }

        return redirect()
            ->route('cod.deposits.show', $updated)
            ->with('status', "Deposit {$updated->deposit_number} marked as {$updated->status}.");
    }

    public function adjust(Request $request, CodCollection $codCollection): RedirectResponse
    {
        $this->authorize('adjust', $codCollection);

        $validated = $request->validate([
            'adjustment_type' => ['required', 'in:shortage,excess,waiver,refund'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        try {
            $adjustment = $this->codService->adjustCod(
                $codCollection,
                $validated['adjustment_type'],
                (string) $validated['amount'],
                $validated['reason'],
                $request->user(),
            );
        } catch (\DomainException $e) {
            return back()->withErrors(['cod' => $e->getMessage()])->withInput();
        }

        return back()->with('status', "Recorded {$adjustment->adjustment_type} adjustment on {$codCollection->collection_number}.");
    }

    public function export(Request $request): StreamedResponse
    {
        $this->authorize('export', CodCollection::class);

        $rows = CodCollection::query()
            ->accessibleBy($request->user())
            ->with(['parcel', 'merchant', 'branch', 'agent', 'deposit'])
            ->latest('collected_at')
            ->get();

        return response()->streamDownload(function () use ($rows): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['Collection #', 'Tracking #', 'Merchant', 'Branch', 'Delivery Man', 'Expected COD', 'Collected COD', 'Adjusted', 'Status', 'Deposit #', 'Collected At']);
            foreach ($rows as $row) {
                fputcsv($handle, [
                    $row->collection_number,
                    $row->parcel?->tracking_number ?? '',
                    $row->merchant?->business_name ?? 'Walk-in',
                    $row->branch?->name ?? '',
                    $row->agent?->name ?? '',
                    $row->expected_amount,
                    $row->collected_amount,
                    $row->adjusted_amount,
                    $row->reconciliation_status,
                    $row->deposit?->deposit_number ?? '',
                    optional($row->collected_at)->toDateTimeString(),
                ]);
            }
            fclose($handle);
        }, 'cod-collections-'.now()->format('Ymd-His').'.csv');
    }
}
