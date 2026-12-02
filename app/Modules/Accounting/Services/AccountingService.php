<?php

namespace App\Modules\Accounting\Services;

use App\Models\User;
use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\AccountGroup;
use App\Modules\Accounting\Models\AccountingPeriod;
use App\Modules\Accounting\Models\Expense;
use App\Modules\Accounting\Models\FiscalYear;
use App\Modules\Accounting\Models\Income;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\JournalEntryLine;
use App\Modules\Cod\Models\BranchCashDeposit;
use App\Modules\Delivery\Models\DeliveryCollection;
use App\Modules\Identity\Services\AuditLogger;
use App\Modules\Parcel\Models\Parcel;
use App\Modules\Settlement\Models\MerchantSettlement;
use App\Modules\Settlement\Models\SettlementPayment;
use App\Support\Money\Money;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AccountingService
{
    /**
     * Lazily initialize system Chart of Accounts groups, default GL accounts, and current open fiscal period.
     *
     * @return array<string, Account>
     */
    public function ensureChartInitialized(int $companyId, ?string $targetDate = null): array
    {
        $groupDefs = [
            ['code' => '1000', 'name' => 'Assets', 'nature' => 'asset'],
            ['code' => '2000', 'name' => 'Liabilities', 'nature' => 'liability'],
            ['code' => '3000', 'name' => 'Equity', 'nature' => 'equity'],
            ['code' => '4000', 'name' => 'Income & Revenue', 'nature' => 'income'],
            ['code' => '5000', 'name' => 'Operating Expenses', 'nature' => 'expense'],
        ];

        $groups = [];
        foreach ($groupDefs as $def) {
            $groups[$def['code']] = AccountGroup::query()->firstOrCreate(
                ['company_id' => $companyId, 'code' => $def['code']],
                ['name' => $def['name'], 'nature' => $def['nature'], 'is_system' => true],
            );
        }

        $accountDefs = [
            ['code' => '1010', 'group' => '1000', 'name' => 'Cash with Delivery Agents', 'type' => 'cash', 'normal' => 'debit'],
            ['code' => '1020', 'group' => '1000', 'name' => 'Branch Cash in Hand', 'type' => 'cash', 'normal' => 'debit'],
            ['code' => '1030', 'group' => '1000', 'name' => 'Bank & MFS Operating Account', 'type' => 'bank', 'normal' => 'debit'],
            ['code' => '1040', 'group' => '1000', 'name' => 'Accounts Receivable', 'type' => 'receivable', 'normal' => 'debit'],
            ['code' => '2010', 'group' => '2000', 'name' => 'COD Payable to Merchants', 'type' => 'payable', 'normal' => 'credit'],
            ['code' => '2020', 'group' => '2000', 'name' => 'Accounts Payable & Accrued Expenses', 'type' => 'payable', 'normal' => 'credit'],
            ['code' => '3010', 'group' => '3000', 'name' => 'Owner Capital & Retained Earnings', 'type' => 'equity', 'normal' => 'credit'],
            ['code' => '4010', 'group' => '4000', 'name' => 'Delivery Service Revenue', 'type' => 'revenue', 'normal' => 'credit'],
            ['code' => '4020', 'group' => '4000', 'name' => 'COD Service Fee Revenue', 'type' => 'revenue', 'normal' => 'credit'],
            ['code' => '4030', 'group' => '4000', 'name' => 'Other Operating Income', 'type' => 'revenue', 'normal' => 'credit'],
            ['code' => '5010', 'group' => '5000', 'name' => 'Delivery & Rider Commissions', 'type' => 'expense', 'normal' => 'debit'],
            ['code' => '5020', 'group' => '5000', 'name' => 'Fuel, Hub & Branch Expense', 'type' => 'expense', 'normal' => 'debit'],
            ['code' => '5030', 'group' => '5000', 'name' => 'Cash Shortage & Discrepancy', 'type' => 'expense', 'normal' => 'debit'],
            ['code' => '5040', 'group' => '5000', 'name' => 'Salaries & Office Overhead', 'type' => 'expense', 'normal' => 'debit'],
        ];

        $accounts = [];
        foreach ($accountDefs as $def) {
            $accounts[$def['code']] = Account::query()->firstOrCreate(
                ['company_id' => $companyId, 'code' => $def['code']],
                [
                    'account_group_id' => $groups[$def['group']]->id,
                    'name' => $def['name'],
                    'account_type' => $def['type'],
                    'normal_balance' => $def['normal'],
                    'is_system' => true,
                    'is_active' => true,
                ],
            );
        }

        $this->ensureFiscalAndPeriodForDate($companyId, $targetDate ?? now()->toDateString());

        return $accounts;
    }

    public function ensureFiscalAndPeriodForDate(int $companyId, string $dateStr): AccountingPeriod
    {
        $date = Carbon::parse($dateStr);
        $year = $date->year;

        $fy = FiscalYear::query()
            ->where('company_id', $companyId)
            ->whereDate('start_date', '<=', $date->toDateString())
            ->whereDate('end_date', '>=', $date->toDateString())
            ->first();

        if (! $fy) {
            $fy = FiscalYear::query()->create([
                'company_id' => $companyId,
                'name' => "FY {$year}",
                'start_date' => "{$year}-01-01",
                'end_date' => "{$year}-12-31",
                'is_closed' => false,
            ]);
        }

        $period = AccountingPeriod::query()
            ->where('company_id', $companyId)
            ->whereDate('start_date', '<=', $date->toDateString())
            ->whereDate('end_date', '>=', $date->toDateString())
            ->first();

        if (! $period) {
            $period = AccountingPeriod::query()->create([
                'company_id' => $companyId,
                'fiscal_year_id' => $fy->id,
                'name' => $date->format('M Y'),
                'start_date' => $date->copy()->startOfMonth()->toDateString(),
                'end_date' => $date->copy()->endOfMonth()->toDateString(),
                'is_locked' => false,
            ]);
        }

        return $period;
    }

    /**
     * Post a strictly balanced double-entry journal / voucher inside an atomic transaction.
     *
     * @param  array<string, mixed>  $header
     * @param  list<array<string, mixed>>  $lines
     */
    public function postJournal(array $header, array $lines, ?User $actor = null): JournalEntry
    {
        if (! empty($header['idempotency_key'])) {
            $existing = JournalEntry::query()->where('idempotency_key', $header['idempotency_key'])->first();
            if ($existing) {
                return $existing->load('lines.account');
            }
        }

        $companyId = (int) $header['company_id'];
        $entryDate = (string) ($header['entry_date'] ?? now()->toDateString());

        if (count($lines) < 2) {
            throw new \DomainException('A double-entry journal requires at least 2 balanced lines (debit and credit).');
        }

        $normalizedLines = [];
        $totalDebit = '0.00';
        $totalCredit = '0.00';

        foreach ($lines as $idx => $line) {
            $debit = Money::normalize($line['debit_amount'] ?? 0);
            $credit = Money::normalize($line['credit_amount'] ?? 0);

            if (Money::compare($debit, '0.00') < 0 || Money::compare($credit, '0.00') < 0) {
                throw new \DomainException('Journal line amounts cannot be negative.');
            }
            if (Money::compare($debit, '0.00') > 0 && Money::compare($credit, '0.00') > 0) {
                throw new \DomainException('A single journal line cannot carry both debit and credit values.');
            }
            if (Money::compare($debit, '0.00') === 0 && Money::compare($credit, '0.00') === 0) {
                continue;
            }

            $totalDebit = Money::add($totalDebit, $debit);
            $totalCredit = Money::add($totalCredit, $credit);

            $normalizedLines[] = [
                'account_id' => (int) $line['account_id'],
                'branch_id' => $line['branch_id'] ?? ($header['branch_id'] ?? null),
                'debit_amount' => $debit,
                'credit_amount' => $credit,
                'memo' => $line['memo'] ?? null,
            ];
        }

        if (count($normalizedLines) < 2 || Money::compare($totalDebit, '0.00') <= 0) {
            throw new \DomainException('Journal entry total must be greater than zero with valid debit and credit lines.');
        }

        if (Money::compare($totalDebit, $totalCredit) !== 0) {
            throw new \DomainException("Journal entry is unbalanced: Total Debit ({$totalDebit}) must equal Total Credit ({$totalCredit}).");
        }

        return DB::transaction(function () use ($header, $companyId, $entryDate, $normalizedLines, $totalDebit, $totalCredit, $actor): JournalEntry {
            $this->ensureChartInitialized($companyId, $entryDate);
            $period = $this->assertDatePostable($companyId, $entryDate);

            // Verify all referenced accounts belong to this company and are active
            $accountIds = array_values(array_unique(array_column($normalizedLines, 'account_id')));
            $validCount = Account::query()
                ->where('company_id', $companyId)
                ->where('is_active', true)
                ->whereIn('id', $accountIds)
                ->count();

            if ($validCount !== count($accountIds)) {
                throw new \DomainException('All accounts on a journal entry must be active accounts belonging to the same company.');
            }

            $prefix = 'JNL-'.Carbon::parse($entryDate)->format('Ymd');
            $seq = (int) JournalEntry::query()->where('entry_number', 'like', $prefix.'-%')->count() + 1;
            $entryNo = sprintf('%s-%06d', $prefix, $seq);
            while (JournalEntry::query()->where('entry_number', $entryNo)->exists()) {
                $seq++;
                $entryNo = sprintf('%s-%06d', $prefix, $seq);
            }

            $entry = JournalEntry::create([
                'company_id' => $companyId,
                'branch_id' => $header['branch_id'] ?? null,
                'fiscal_year_id' => $period->fiscal_year_id,
                'accounting_period_id' => $period->id,
                'entry_number' => $entryNo,
                'voucher_type' => $header['voucher_type'] ?? 'journal',
                'entry_date' => $entryDate,
                'reference_type' => $header['reference_type'] ?? null,
                'reference_id' => $header['reference_id'] ?? null,
                'idempotency_key' => $header['idempotency_key'] ?? null,
                'description' => $header['description'],
                'total_debit' => $totalDebit,
                'total_credit' => $totalCredit,
                'status' => 'posted',
                'reversed_entry_id' => $header['reversed_entry_id'] ?? null,
                'created_by' => $actor?->id,
                'approved_by' => $actor?->id,
                'posted_at' => now(),
            ]);

            foreach ($normalizedLines as $l) {
                JournalEntryLine::create(array_merge($l, [
                    'journal_entry_id' => $entry->id,
                    'created_at' => now(),
                ]));
            }

            AuditLogger::log('journal_posted', 'accounting', $entry, null, ['total' => $totalDebit, 'voucher_type' => $entry->voucher_type], "Posted {$entryNo}: {$entry->description}", $actor?->id);

            return $entry->load('lines.account');
        });
    }

    public function reverseJournal(JournalEntry $entry, User $actor, string $reason, ?string $reversalDate = null): JournalEntry
    {
        return DB::transaction(function () use ($entry, $actor, $reason, $reversalDate): JournalEntry {
            /** @var JournalEntry $locked */
            $locked = JournalEntry::query()->with('lines')->lockForUpdate()->findOrFail($entry->id);

            if ($locked->status !== 'posted') {
                throw new \DomainException('Only posted journal entries can be reversed.');
            }

            $targetDate = $reversalDate ?? now()->toDateString();
            $this->assertDatePostable($locked->company_id, $targetDate);

            $swapLines = [];
            foreach ($locked->lines as $line) {
                $swapLines[] = [
                    'account_id' => $line->account_id,
                    'branch_id' => $line->branch_id,
                    'debit_amount' => $line->credit_amount,
                    'credit_amount' => $line->debit_amount,
                    'memo' => "Reversal of {$locked->entry_number}: ".($line->memo ?? ''),
                ];
            }

            $reversal = $this->postJournal([
                'company_id' => $locked->company_id,
                'branch_id' => $locked->branch_id,
                'voucher_type' => 'reversal',
                'entry_date' => $targetDate,
                'reference_type' => 'journal_entry',
                'reference_id' => $locked->id,
                'reversed_entry_id' => $locked->id,
                'idempotency_key' => "rev-jnl:{$locked->id}",
                'description' => "Reversal of {$locked->entry_number}: {$reason}",
            ], $swapLines, $actor);

            $locked->update([
                'status' => 'reversed',
                'reversal_reason' => $reason,
            ]);

            AuditLogger::log('journal_reversed', 'accounting', $locked, null, ['reversal_entry' => $reversal->entry_number, 'reason' => $reason], "Reversed {$locked->entry_number}", $actor->id);

            return $reversal;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function recordIncome(array $data, User $actor): Income
    {
        if (! empty($data['idempotency_key'])) {
            $existing = Income::query()->where('idempotency_key', $data['idempotency_key'])->first();
            if ($existing) {
                return $existing;
            }
        }

        return DB::transaction(function () use ($data, $actor): Income {
            $companyId = (int) $data['company_id'];
            $dateStr = (string) $data['income_date'];
            $amount = Money::normalize($data['amount']);
            if (Money::compare($amount, '0.00') <= 0) {
                throw new \DomainException('Income amount must be greater than zero.');
            }

            $accounts = $this->ensureChartInitialized($companyId, $dateStr);
            $incomeAccId = (int) ($data['income_account_id'] ?? $accounts['4030']->id);
            $depositAccId = (int) ($data['deposit_account_id'] ?? $accounts['1020']->id);

            $journal = $this->postJournal([
                'company_id' => $companyId,
                'branch_id' => $data['branch_id'] ?? null,
                'voucher_type' => 'receipt',
                'entry_date' => $dateStr,
                'reference_type' => 'income',
                'idempotency_key' => ! empty($data['idempotency_key']) ? "jnl-{$data['idempotency_key']}" : null,
                'description' => "Operating Income ({$data['category']}): {$data['description']}",
            ], [
                ['account_id' => $depositAccId, 'debit_amount' => $amount, 'credit_amount' => '0.00', 'memo' => $data['description']],
                ['account_id' => $incomeAccId, 'debit_amount' => '0.00', 'credit_amount' => $amount, 'memo' => $data['category']],
            ], $actor);

            $prefix = 'INC-'.Carbon::parse($dateStr)->format('Ymd');
            $seq = (int) Income::query()->where('income_number', 'like', $prefix.'-%')->count() + 1;
            $incNo = sprintf('%s-%06d', $prefix, $seq);
            while (Income::query()->where('income_number', $incNo)->exists()) {
                $seq++;
                $incNo = sprintf('%s-%06d', $prefix, $seq);
            }

            return Income::create([
                'company_id' => $companyId,
                'branch_id' => $data['branch_id'] ?? null,
                'income_account_id' => $incomeAccId,
                'deposit_account_id' => $depositAccId,
                'journal_entry_id' => $journal->id,
                'parcel_id' => $data['parcel_id'] ?? null,
                'income_number' => $incNo,
                'category' => $data['category'],
                'income_date' => $dateStr,
                'amount' => $amount,
                'reference' => $data['reference'] ?? null,
                'description' => $data['description'],
                'idempotency_key' => $data['idempotency_key'] ?? null,
                'created_by' => $actor->id,
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function recordExpense(array $data, User $actor): Expense
    {
        if (! empty($data['idempotency_key'])) {
            $existing = Expense::query()->where('idempotency_key', $data['idempotency_key'])->first();
            if ($existing) {
                return $existing;
            }
        }

        return DB::transaction(function () use ($data, $actor): Expense {
            $companyId = (int) $data['company_id'];
            $dateStr = (string) $data['expense_date'];
            $amount = Money::normalize($data['amount']);
            if (Money::compare($amount, '0.00') <= 0) {
                throw new \DomainException('Expense amount must be greater than zero.');
            }

            $accounts = $this->ensureChartInitialized($companyId, $dateStr);
            $expenseAccId = (int) ($data['expense_account_id'] ?? $accounts['5020']->id);
            $paymentAccId = (int) ($data['payment_account_id'] ?? $accounts['1020']->id);

            $journal = $this->postJournal([
                'company_id' => $companyId,
                'branch_id' => $data['branch_id'] ?? null,
                'voucher_type' => 'payment',
                'entry_date' => $dateStr,
                'reference_type' => 'expense',
                'idempotency_key' => ! empty($data['idempotency_key']) ? "jnl-{$data['idempotency_key']}" : null,
                'description' => "Operating Expense ({$data['category']}): {$data['description']}",
            ], [
                ['account_id' => $expenseAccId, 'debit_amount' => $amount, 'credit_amount' => '0.00', 'memo' => $data['category']],
                ['account_id' => $paymentAccId, 'debit_amount' => '0.00', 'credit_amount' => $amount, 'memo' => $data['description']],
            ], $actor);

            $prefix = 'EXP-'.Carbon::parse($dateStr)->format('Ymd');
            $seq = (int) Expense::query()->where('expense_number', 'like', $prefix.'-%')->count() + 1;
            $expNo = sprintf('%s-%06d', $prefix, $seq);
            while (Expense::query()->where('expense_number', $expNo)->exists()) {
                $seq++;
                $expNo = sprintf('%s-%06d', $prefix, $seq);
            }

            return Expense::create([
                'company_id' => $companyId,
                'branch_id' => $data['branch_id'] ?? null,
                'expense_account_id' => $expenseAccId,
                'payment_account_id' => $paymentAccId,
                'journal_entry_id' => $journal->id,
                'expense_number' => $expNo,
                'category' => $data['category'],
                'expense_date' => $dateStr,
                'amount' => $amount,
                'reference' => $data['reference'] ?? null,
                'description' => $data['description'],
                'approval_status' => 'approved',
                'idempotency_key' => $data['idempotency_key'] ?? null,
                'created_by' => $actor->id,
                'approved_by' => $actor->id,
            ]);
        });
    }

    /**
     * Auto-post double-entry accounting for parcel delivery separating pass-through COD Liability from Delivery Revenue.
     */
    public function recordDeliveredParcelAccounting(Parcel $parcel, ?DeliveryCollection $collection, ?User $actor = null): void
    {
        if (! Schema::hasTable('accounts') || ! Schema::hasTable('journal_entries')) {
            return;
        }

        $today = now()->toDateString();
        $accounts = $this->ensureChartInitialized($parcel->company_id, $today);
        $collectedCod = $collection ? Money::normalize($collection->collected_amount) : '0.00';

        $charge = $parcel->charge;
        $delFee = '0.00';
        $codFee = '0.00';
        if ($charge) {
            $gross = Money::add(
                Money::add($charge->delivery_charge, $charge->extra_weight_charge),
                Money::add(
                    Money::add($charge->fragile_charge, $charge->express_charge),
                    Money::add($charge->packaging_charge, Money::add($charge->insurance_charge, $charge->remote_charge)),
                ),
            );
            $netFee = Money::sub($gross, $charge->discount_amount);
            $delFee = Money::compare($netFee, '0.00') > 0 ? $netFee : '0.00';
            $codFee = Money::normalize($charge->cod_charge);
        }
        $totalEarned = Money::add($delFee, $codFee);

        $lines = [];
        $branchId = $collection?->branch_id ?? $parcel->destination_branch_id ?? $parcel->origin_branch_id;

        if (Money::compare($collectedCod, '0.00') > 0) {
            $lines[] = ['account_id' => $accounts['1010']->id, 'branch_id' => $branchId, 'debit_amount' => $collectedCod, 'credit_amount' => '0.00', 'memo' => "COD cash collected ({$parcel->tracking_number})"];
            $lines[] = ['account_id' => $accounts['2010']->id, 'branch_id' => $branchId, 'debit_amount' => '0.00', 'credit_amount' => $collectedCod, 'memo' => "Pass-through COD liability ({$parcel->tracking_number})"];
        }

        if ($parcel->merchant_id && $parcel->payment_type === 'cod' && Money::compare($totalEarned, '0.00') > 0) {
            $lines[] = ['account_id' => $accounts['2010']->id, 'branch_id' => $branchId, 'debit_amount' => $totalEarned, 'credit_amount' => '0.00', 'memo' => "Fee deduction from merchant payable ({$parcel->tracking_number})"];
            if (Money::compare($delFee, '0.00') > 0) {
                $lines[] = ['account_id' => $accounts['4010']->id, 'branch_id' => $branchId, 'debit_amount' => '0.00', 'credit_amount' => $delFee, 'memo' => 'Delivery fee recognized'];
            }
            if (Money::compare($codFee, '0.00') > 0) {
                $lines[] = ['account_id' => $accounts['4020']->id, 'branch_id' => $branchId, 'debit_amount' => '0.00', 'credit_amount' => $codFee, 'memo' => 'COD fee recognized'];
            }
        } elseif (Money::compare($totalEarned, '0.00') > 0) {
            $lines[] = ['account_id' => $accounts['1020']->id, 'branch_id' => $branchId, 'debit_amount' => $totalEarned, 'credit_amount' => '0.00', 'memo' => "Prepaid parcel service charge ({$parcel->tracking_number})"];
            $lines[] = ['account_id' => $accounts['4010']->id, 'branch_id' => $branchId, 'debit_amount' => '0.00', 'credit_amount' => $totalEarned, 'memo' => 'Delivery revenue recognized'];
        }

        $journal = null;
        if (count($lines) >= 2) {
            $journal = $this->postJournal([
                'company_id' => $parcel->company_id,
                'branch_id' => $branchId,
                'voucher_type' => 'auto_delivery',
                'entry_date' => $today,
                'reference_type' => 'parcel',
                'reference_id' => $parcel->id,
                'idempotency_key' => "jnl-del:{$parcel->id}",
                'description' => "Delivery financial recognition for {$parcel->tracking_number}",
            ], $lines, $actor);
        }

        if (Money::compare($totalEarned, '0.00') > 0 && Schema::hasTable('incomes')) {
            $incKey = "inc-del:{$parcel->id}";
            if (! Income::query()->where('idempotency_key', $incKey)->exists()) {
                $prefix = 'INC-'.now()->format('Ymd');
                $seq = (int) Income::query()->where('income_number', 'like', $prefix.'-%')->count() + 1;
                $incNo = sprintf('%s-%06d', $prefix, $seq);
                while (Income::query()->where('income_number', $incNo)->exists()) {
                    $seq++;
                    $incNo = sprintf('%s-%06d', $prefix, $seq);
                }

                Income::create([
                    'company_id' => $parcel->company_id,
                    'branch_id' => $branchId,
                    'income_account_id' => $accounts['4010']->id,
                    'deposit_account_id' => $accounts['1010']->id,
                    'journal_entry_id' => $journal?->id,
                    'parcel_id' => $parcel->id,
                    'income_number' => $incNo,
                    'category' => 'delivery_service',
                    'income_date' => $today,
                    'amount' => $totalEarned,
                    'reference' => $parcel->tracking_number,
                    'description' => "Recognized service revenue for {$parcel->tracking_number}",
                    'idempotency_key' => $incKey,
                    'created_by' => $actor?->id,
                ]);
            }
        }
    }

    public function recordCashDepositVerificationAccounting(BranchCashDeposit $deposit, string $expectedSum, User $verifier): void
    {
        if (! Schema::hasTable('accounts') || ! Schema::hasTable('journal_entries')) {
            return;
        }

        $today = now()->toDateString();
        $accounts = $this->ensureChartInitialized($deposit->company_id, $today);
        $verified = Money::normalize($deposit->verified_amount ?? '0.00');
        $expected = Money::normalize($expectedSum);

        $lines = [];
        if (Money::compare($verified, '0.00') > 0) {
            $lines[] = ['account_id' => $accounts['1020']->id, 'branch_id' => $deposit->branch_id, 'debit_amount' => $verified, 'credit_amount' => '0.00', 'memo' => "Verified cash from {$deposit->deposit_number}"];
        }
        $lines[] = ['account_id' => $accounts['1010']->id, 'branch_id' => $deposit->branch_id, 'debit_amount' => '0.00', 'credit_amount' => $expected, 'memo' => "Clears rider cash held ({$deposit->deposit_number})"];

        $diff = Money::sub($expected, $verified);
        if (Money::compare($diff, '0.00') > 0) {
            $lines[] = ['account_id' => $accounts['5030']->id, 'branch_id' => $deposit->branch_id, 'debit_amount' => $diff, 'credit_amount' => '0.00', 'memo' => 'Cash shortage on deposit verification'];
        } elseif (Money::compare($diff, '0.00') < 0) {
            $excess = Money::sub($verified, $expected);
            $lines[] = ['account_id' => $accounts['4030']->id, 'branch_id' => $deposit->branch_id, 'debit_amount' => '0.00', 'credit_amount' => $excess, 'memo' => 'Cash excess on deposit verification'];
        }

        $this->postJournal([
            'company_id' => $deposit->company_id,
            'branch_id' => $deposit->branch_id,
            'voucher_type' => 'auto_deposit',
            'entry_date' => $today,
            'reference_type' => 'branch_cash_deposit',
            'reference_id' => $deposit->id,
            'idempotency_key' => "jnl-dep:{$deposit->id}",
            'description' => "Branch cash verification {$deposit->deposit_number}",
        ], $lines, $verifier);
    }

    public function recordSettlementPaymentAccounting(MerchantSettlement $settlement, SettlementPayment $payment, User $actor): void
    {
        if (! Schema::hasTable('accounts') || ! Schema::hasTable('journal_entries')) {
            return;
        }

        $today = now()->toDateString();
        $accounts = $this->ensureChartInitialized($settlement->company_id, $today);
        $creditAccount = $payment->payment_method === 'cash' ? $accounts['1020'] : $accounts['1030'];

        $this->postJournal([
            'company_id' => $settlement->company_id,
            'branch_id' => $settlement->branch_id,
            'voucher_type' => 'auto_settlement',
            'entry_date' => $today,
            'reference_type' => 'settlement_payment',
            'reference_id' => $payment->id,
            'idempotency_key' => "jnl-pay:{$payment->id}",
            'description' => "Merchant settlement payout {$payment->payment_number} ({$settlement->settlement_number})",
        ], [
            ['account_id' => $accounts['2010']->id, 'branch_id' => $settlement->branch_id, 'debit_amount' => $payment->amount, 'credit_amount' => '0.00', 'memo' => "Clears COD liability ({$settlement->settlement_number})"],
            ['account_id' => $creditAccount->id, 'branch_id' => $settlement->branch_id, 'debit_amount' => '0.00', 'credit_amount' => $payment->amount, 'memo' => "Ref: {$payment->payment_reference}"],
        ], $actor);
    }

    /**
     * Build Trial Balance as of a given date strictly from immutable GL postings.
     *
     * @return array<string, mixed>
     */
    public function trialBalance(int $companyId, string $asOfDate, ?int $branchId = null): array
    {
        $this->ensureChartInitialized($companyId, $asOfDate);

        $accounts = Account::query()
            ->where('company_id', $companyId)
            ->with('group:id,code,name,nature')
            ->orderBy('code')
            ->get();

        $agg = DB::table('journal_entry_lines as l')
            ->join('journal_entries as j', 'j.id', '=', 'l.journal_entry_id')
            ->where('j.company_id', $companyId)
            ->whereIn('j.status', ['posted', 'reversed'])
            ->whereDate('j.entry_date', '<=', $asOfDate)
            ->when($branchId, fn ($q) => $q->where('l.branch_id', $branchId))
            ->groupBy('l.account_id')
            ->selectRaw('l.account_id, COALESCE(SUM(l.debit_amount), 0) as sum_debit, COALESCE(SUM(l.credit_amount), 0) as sum_credit')
            ->get()
            ->keyBy('account_id');

        $rows = [];
        $grandDebit = '0.00';
        $grandCredit = '0.00';

        foreach ($accounts as $acct) {
            $openDr = ($acct->normal_balance === 'debit' && (float) $acct->opening_balance > 0) ? Money::normalize($acct->opening_balance) : '0.00';
            $openCr = ($acct->normal_balance === 'credit' && (float) $acct->opening_balance > 0) ? Money::normalize($acct->opening_balance) : '0.00';

            $rowAgg = $agg->get($acct->id);
            $drTotal = Money::add($openDr, number_format((float) ($rowAgg->sum_debit ?? 0), 2, '.', ''));
            $crTotal = Money::add($openCr, number_format((float) ($rowAgg->sum_credit ?? 0), 2, '.', ''));

            if (Money::compare($drTotal, '0.00') === 0 && Money::compare($crTotal, '0.00') === 0) {
                continue;
            }

            $netDiff = Money::sub($drTotal, $crTotal);
            $closingDebit = Money::compare($netDiff, '0.00') > 0 ? $netDiff : '0.00';
            $closingCredit = Money::compare($netDiff, '0.00') < 0 ? Money::sub($crTotal, $drTotal) : '0.00';

            $grandDebit = Money::add($grandDebit, $closingDebit);
            $grandCredit = Money::add($grandCredit, $closingCredit);

            $rows[] = [
                'account' => $acct,
                'nature' => $acct->group?->nature ?? 'asset',
                'debit_turnover' => $drTotal,
                'credit_turnover' => $crTotal,
                'closing_debit' => $closingDebit,
                'closing_credit' => $closingCredit,
                'net_balance' => $acct->normal_balance === 'debit' ? $netDiff : Money::sub($crTotal, $drTotal),
            ];
        }

        return [
            'rows' => $rows,
            'total_debit' => $grandDebit,
            'total_credit' => $grandCredit,
            'is_balanced' => Money::compare($grandDebit, $grandCredit) === 0,
        ];
    }

    /**
     * Build Income Statement (Profit & Loss) for a date range.
     *
     * @return array<string, mixed>
     */
    public function profitAndLoss(int $companyId, string $fromDate, string $toDate, ?int $branchId = null): array
    {
        $this->ensureChartInitialized($companyId, $toDate);

        $accounts = Account::query()
            ->where('company_id', $companyId)
            ->with('group:id,code,name,nature')
            ->whereHas('group', fn ($q) => $q->whereIn('nature', ['income', 'expense']))
            ->orderBy('code')
            ->get();

        $agg = DB::table('journal_entry_lines as l')
            ->join('journal_entries as j', 'j.id', '=', 'l.journal_entry_id')
            ->where('j.company_id', $companyId)
            ->whereIn('j.status', ['posted', 'reversed'])
            ->whereDate('j.entry_date', '>=', $fromDate)
            ->whereDate('j.entry_date', '<=', $toDate)
            ->when($branchId, fn ($q) => $q->where('l.branch_id', $branchId))
            ->groupBy('l.account_id')
            ->selectRaw('l.account_id, COALESCE(SUM(l.debit_amount), 0) as sum_debit, COALESCE(SUM(l.credit_amount), 0) as sum_credit')
            ->get()
            ->keyBy('account_id');

        $incomeAccounts = [];
        $expenseAccounts = [];
        $totalIncome = '0.00';
        $totalExpense = '0.00';

        foreach ($accounts as $acct) {
            $rowAgg = $agg->get($acct->id);
            $dr = number_format((float) ($rowAgg->sum_debit ?? 0), 2, '.', '');
            $cr = number_format((float) ($rowAgg->sum_credit ?? 0), 2, '.', '');

            if ($acct->group->nature === 'income') {
                $bal = Money::sub($cr, $dr);
                if (Money::compare($bal, '0.00') !== 0) {
                    $incomeAccounts[] = ['account' => $acct, 'amount' => $bal];
                    $totalIncome = Money::add($totalIncome, $bal);
                }
            } else {
                $bal = Money::sub($dr, $cr);
                if (Money::compare($bal, '0.00') !== 0) {
                    $expenseAccounts[] = ['account' => $acct, 'amount' => $bal];
                    $totalExpense = Money::add($totalExpense, $bal);
                }
            }
        }

        return [
            'income_accounts' => $incomeAccounts,
            'expense_accounts' => $expenseAccounts,
            'total_income' => $totalIncome,
            'total_expense' => $totalExpense,
            'net_profit' => Money::sub($totalIncome, $totalExpense),
        ];
    }

    /**
     * Build Balance Sheet as of a given date preserving Assets = Liabilities + Equity + Net Profit.
     *
     * @return array<string, mixed>
     */
    public function balanceSheet(int $companyId, string $asOfDate, ?int $branchId = null): array
    {
        $tb = $this->trialBalance($companyId, $asOfDate, $branchId);
        $pnl = $this->profitAndLoss($companyId, '1970-01-01', $asOfDate, $branchId);

        $assets = [];
        $liabilities = [];
        $equities = [];
        $totalAssets = '0.00';
        $totalLiabilities = '0.00';
        $totalEquity = '0.00';

        foreach ($tb['rows'] as $row) {
            $nature = $row['nature'];
            $bal = $row['net_balance'];
            if ($nature === 'asset') {
                $assets[] = ['account' => $row['account'], 'amount' => $bal];
                $totalAssets = Money::add($totalAssets, $bal);
            } elseif ($nature === 'liability') {
                $liabilities[] = ['account' => $row['account'], 'amount' => $bal];
                $totalLiabilities = Money::add($totalLiabilities, $bal);
            } elseif ($nature === 'equity') {
                $equities[] = ['account' => $row['account'], 'amount' => $bal];
                $totalEquity = Money::add($totalEquity, $bal);
            }
        }

        $totalLiabilitiesAndEquity = Money::add(
            Money::add($totalLiabilities, $totalEquity),
            $pnl['net_profit'],
        );

        return [
            'assets' => $assets,
            'liabilities' => $liabilities,
            'equities' => $equities,
            'total_assets' => $totalAssets,
            'total_liabilities' => $totalLiabilities,
            'total_equity' => $totalEquity,
            'current_net_profit' => $pnl['net_profit'],
            'total_liabilities_and_equity' => $totalLiabilitiesAndEquity,
            'is_balanced' => Money::compare($totalAssets, $totalLiabilitiesAndEquity) === 0,
        ];
    }

    private function assertDatePostable(int $companyId, string $entryDate): AccountingPeriod
    {
        $period = $this->ensureFiscalAndPeriodForDate($companyId, $entryDate);
        $period->loadMissing('fiscalYear');

        if ($period->fiscalYear?->is_closed) {
            throw new \DomainException("Fiscal year [{$period->fiscalYear->name}] is closed; entries on {$entryDate} are blocked.");
        }

        if ($period->is_locked) {
            throw new \DomainException("Accounting period [{$period->name}] is locked; entries on {$entryDate} are blocked.");
        }

        return $period;
    }
}
