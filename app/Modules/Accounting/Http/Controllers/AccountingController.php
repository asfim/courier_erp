<?php

namespace App\Modules\Accounting\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\AccountGroup;
use App\Modules\Accounting\Models\AccountingPeriod;
use App\Modules\Accounting\Models\Expense;
use App\Modules\Accounting\Models\FiscalYear;
use App\Modules\Accounting\Models\Income;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\JournalEntryLine;
use App\Modules\Accounting\Services\AccountingService;
use App\Modules\Identity\Services\AccessScopeService;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Company;
use App\Support\Money\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AccountingController extends Controller
{
    public function __construct(
        private readonly AccessScopeService $scopeService,
        private readonly AccountingService $accountingService,
    ) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Account::class);
        $user = $request->user();
        $companyId = $this->resolveCompanyId($user, $request);

        $this->accountingService->ensureChartInitialized($companyId);

        $groups = AccountGroup::query()->where('company_id', $companyId)->orderBy('code')->get();
        $accounts = Account::query()
            ->where('company_id', $companyId)
            ->with('group:id,code,name,nature')
            ->orderBy('code')
            ->get();

        $trial = $this->accountingService->trialBalance($companyId, now()->toDateString());
        $balanceMap = collect($trial['rows'])->keyBy(fn ($r) => $r['account']->id);

        $voucherType = $request->string('voucher_type')->toString();
        $journals = JournalEntry::query()
            ->accessibleBy($user)
            ->where('company_id', $companyId)
            ->with(['branch:id,name', 'creator:id,name'])
            ->when($voucherType !== '', fn ($q) => $q->where('voucher_type', $voucherType))
            ->latest('id')
            ->paginate(15, ['*'], 'jnl_page')
            ->withQueryString();

        $incomes = Income::query()
            ->accessibleBy($user)
            ->where('company_id', $companyId)
            ->with(['branch:id,name', 'incomeAccount:id,name'])
            ->latest('income_date')
            ->latest('id')
            ->limit(25)
            ->get();

        $expenses = Expense::query()
            ->accessibleBy($user)
            ->where('company_id', $companyId)
            ->with(['branch:id,name', 'expenseAccount:id,name'])
            ->latest('expense_date')
            ->latest('id')
            ->limit(25)
            ->get();

        $periods = AccountingPeriod::query()
            ->where('company_id', $companyId)
            ->with('fiscalYear:id,name,is_closed')
            ->orderByDesc('start_date')
            ->get();

        $branches = Branch::query()->where('company_id', $companyId)->where('operating_status', 'active')->orderBy('name')->get();
        $pnlThisMonth = $this->accountingService->profitAndLoss(
            $companyId,
            now()->startOfMonth()->toDateString(),
            now()->toDateString(),
        );

        return view('modules.accounting.index', compact(
            'companyId',
            'groups',
            'accounts',
            'balanceMap',
            'journals',
            'incomes',
            'expenses',
            'periods',
            'branches',
            'pnlThisMonth',
            'voucherType',
        ));
    }

    public function storeAccount(Request $request): RedirectResponse
    {
        $this->authorize('create', Account::class);
        $user = $request->user();
        $companyId = $this->resolveCompanyId($user, $request);

        $validated = $request->validate([
            'account_group_id' => ['required', 'integer', 'exists:account_groups,id'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'code' => ['required', 'string', 'max:30', Rule::unique('accounts', 'code')->where('company_id', $companyId)],
            'name' => ['required', 'string', 'max:140'],
            'account_type' => ['required', 'in:cash,bank,mobile_wallet,receivable,payable,revenue,expense,equity,other'],
            'opening_balance' => ['nullable', 'numeric', 'min:0'],
            'description' => ['nullable', 'string', 'max:300'],
        ]);

        $group = AccountGroup::query()->findOrFail((int) $validated['account_group_id']);
        if ((int) $group->company_id !== $companyId) {
            abort(403);
        }

        $normalBalance = in_array($group->nature, ['asset', 'expense'], true) ? 'debit' : 'credit';

        $account = Account::create([
            'company_id' => $companyId,
            'account_group_id' => $group->id,
            'branch_id' => $validated['branch_id'] ?? null,
            'code' => strtoupper(trim($validated['code'])),
            'name' => $validated['name'],
            'account_type' => $validated['account_type'],
            'normal_balance' => $normalBalance,
            'opening_balance' => $validated['opening_balance'] ?? '0.00',
            'is_system' => false,
            'is_active' => true,
            'description' => $validated['description'] ?? null,
        ]);

        return back()->with('status', "Created ledger account [{$account->code}] {$account->name}.");
    }

    public function showAccount(Request $request, Account $account): View
    {
        $this->authorize('view', $account);
        $account->load('group', 'branch');

        $lines = JournalEntryLine::query()
            ->where('account_id', $account->id)
            ->whereHas('journalEntry', fn ($q) => $q->whereIn('status', ['posted', 'reversed']))
            ->with(['journalEntry:id,entry_number,entry_date,voucher_type,description,status', 'branch:id,name'])
            ->orderBy('id')
            ->paginate(30);

        return view('modules.accounting.account-ledger', compact('account', 'lines'));
    }

    public function createJournal(Request $request): View
    {
        $this->authorize('create', JournalEntry::class);
        $user = $request->user();
        $companyId = $this->resolveCompanyId($user, $request);
        $this->accountingService->ensureChartInitialized($companyId);

        $accounts = Account::query()->where('company_id', $companyId)->where('is_active', true)->orderBy('code')->get();
        $branches = Branch::query()->where('company_id', $companyId)->where('operating_status', 'active')->orderBy('name')->get();

        return view('modules.accounting.create-journal', compact('companyId', 'accounts', 'branches'));
    }

    public function storeJournal(Request $request): RedirectResponse
    {
        $this->authorize('create', JournalEntry::class);
        $user = $request->user();
        $companyId = $this->resolveCompanyId($user, $request);

        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'voucher_type' => ['required', 'in:journal,payment,receipt,contra'],
            'entry_date' => ['required', 'date'],
            'description' => ['required', 'string', 'max:500'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
            'lines' => ['required', 'array', 'min:2'],
            'lines.*.account_id' => ['required', 'integer', 'exists:accounts,id'],
            'lines.*.debit_amount' => ['nullable', 'numeric', 'min:0'],
            'lines.*.credit_amount' => ['nullable', 'numeric', 'min:0'],
            'lines.*.memo' => ['nullable', 'string', 'max:300'],
        ]);

        if (! empty($validated['branch_id'])) {
            $br = Branch::query()->findOrFail((int) $validated['branch_id']);
            if ((int) $br->company_id !== $companyId) {
                abort(403);
            }
        }

        try {
            $entry = $this->accountingService->postJournal([
                'company_id' => $companyId,
                'branch_id' => $validated['branch_id'] ?? null,
                'voucher_type' => $validated['voucher_type'],
                'entry_date' => $validated['entry_date'],
                'description' => $validated['description'],
                'idempotency_key' => $validated['idempotency_key'] ?? null,
            ], $validated['lines'], $user);
        } catch (\DomainException $e) {
            return back()->withErrors(['accounting' => $e->getMessage()])->withInput();
        }

        return redirect()
            ->route('accounting.journals.show', $entry)
            ->with('status', "Posted {$entry->entry_number} (Balanced {$entry->total_debit}).");
    }

    public function showJournal(JournalEntry $journalEntry): View
    {
        $this->authorize('view', $journalEntry);
        $journalEntry->load(['company', 'branch', 'period', 'lines.account', 'lines.branch', 'creator', 'approver', 'reversedEntry']);

        return view('modules.accounting.show-journal', compact('journalEntry'));
    }

    public function reverseJournal(Request $request, JournalEntry $journalEntry): RedirectResponse
    {
        $this->authorize('reverse', $journalEntry);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
            'reversal_date' => ['nullable', 'date'],
        ]);

        try {
            $rev = $this->accountingService->reverseJournal(
                $journalEntry,
                $request->user(),
                $validated['reason'],
                $validated['reversal_date'] ?? null,
            );
        } catch (\DomainException $e) {
            return back()->withErrors(['accounting' => $e->getMessage()]);
        }

        return redirect()
            ->route('accounting.journals.show', $rev)
            ->with('status', "Created reversal voucher {$rev->entry_number} for {$journalEntry->entry_number}.");
    }

    public function storeIncome(Request $request): RedirectResponse
    {
        $this->authorize('create', JournalEntry::class);
        $user = $request->user();
        $companyId = $this->resolveCompanyId($user, $request);

        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'category' => ['required', Rule::in(array_keys(Income::CATEGORIES))],
            'income_date' => ['required', 'date'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'income_account_id' => ['nullable', 'integer', 'exists:accounts,id'],
            'deposit_account_id' => ['nullable', 'integer', 'exists:accounts,id'],
            'reference' => ['nullable', 'string', 'max:120'],
            'description' => ['required', 'string', 'max:500'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
        ]);

        try {
            $inc = $this->accountingService->recordIncome(array_merge($validated, ['company_id' => $companyId]), $user);
        } catch (\DomainException $e) {
            return back()->withErrors(['accounting' => $e->getMessage()])->withInput();
        }

        return back()->with('status', "Recorded income {$inc->income_number} ({$inc->amount}).");
    }

    public function storeExpense(Request $request): RedirectResponse
    {
        $this->authorize('create', JournalEntry::class);
        $user = $request->user();
        $companyId = $this->resolveCompanyId($user, $request);

        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'category' => ['required', Rule::in(array_keys(Expense::CATEGORIES))],
            'expense_date' => ['required', 'date'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'expense_account_id' => ['nullable', 'integer', 'exists:accounts,id'],
            'payment_account_id' => ['nullable', 'integer', 'exists:accounts,id'],
            'reference' => ['nullable', 'string', 'max:120'],
            'description' => ['required', 'string', 'max:500'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
        ]);

        try {
            $exp = $this->accountingService->recordExpense(array_merge($validated, ['company_id' => $companyId]), $user);
        } catch (\DomainException $e) {
            return back()->withErrors(['accounting' => $e->getMessage()])->withInput();
        }

        return back()->with('status', "Recorded expense {$exp->expense_number} ({$exp->amount}).");
    }

    public function togglePeriodLock(Request $request, AccountingPeriod $accountingPeriod): RedirectResponse
    {
        $this->authorize('manageSettings', JournalEntry::class);
        $user = $request->user();

        if (! $user->isSuperAdmin() && ! $user->canAccessCompany($accountingPeriod->company_id)) {
            abort(403);
        }

        $lock = ! $accountingPeriod->is_locked;
        $accountingPeriod->update([
            'is_locked' => $lock,
            'locked_by' => $lock ? $user->id : null,
            'locked_at' => $lock ? now() : null,
        ]);

        return back()->with('status', "Period [{$accountingPeriod->name}] is now ".($lock ? 'locked' : 'unlocked').'.');
    }

    public function reports(Request $request): View
    {
        $this->authorize('viewAny', Account::class);
        $user = $request->user();
        $companyId = $this->resolveCompanyId($user, $request);

        $fromDate = $request->string('from_date')->toString() ?: now()->startOfMonth()->toDateString();
        $asOfDate = $request->string('as_of_date')->toString() ?: now()->toDateString();
        $branchId = $request->integer('branch_id') ?: null;

        $trialBalance = $this->accountingService->trialBalance($companyId, $asOfDate, $branchId);
        $profitAndLoss = $this->accountingService->profitAndLoss($companyId, $fromDate, $asOfDate, $branchId);
        $balanceSheet = $this->accountingService->balanceSheet($companyId, $asOfDate, $branchId);
        $branches = Branch::query()->where('company_id', $companyId)->orderBy('name')->get();

        return view('modules.accounting.reports', compact(
            'trialBalance',
            'profitAndLoss',
            'balanceSheet',
            'branches',
            'fromDate',
            'asOfDate',
            'branchId',
        ));
    }

    private function resolveCompanyId(User $user, Request $request): int
    {
        if (! $user->isSuperAdmin()) {
            return (int) ($user->company_id ?? -1);
        }

        return (int) ($request->integer('company_id')
            ?: $this->scopeService->activeCompanyId($user)
            ?: Company::query()->value('id'));
    }
}
