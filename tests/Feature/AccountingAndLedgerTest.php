<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\AccountingPeriod;
use App\Modules\Accounting\Models\Expense;
use App\Modules\Accounting\Models\Income;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Services\AccountingService;
use App\Modules\Cod\Models\CodCollection;
use App\Modules\Cod\Services\CodReconciliationService;
use App\Modules\Delivery\Services\DeliveryService;
use App\Modules\Merchant\Models\Merchant;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Company;
use App\Modules\Parcel\Services\ParcelBookingService;
use App\Modules\Parcel\Services\ParcelStateMachine;
use App\Modules\Report\Services\DashboardQueryService;
use App\Modules\Settlement\Services\SettlementService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class AccountingAndLedgerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    /**
     * @return array<string, mixed>
     */
    private function seedEnvironment(): array
    {
        $companyA = Company::create(['name' => 'Alpha Express', 'code' => 'ALP', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'status' => 'active']);
        $companyB = Company::create(['name' => 'Beta Express', 'code' => 'BET', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'status' => 'active']);

        $branchA = Branch::create(['company_id' => $companyA->id, 'name' => 'Dhaka HQ', 'code' => 'DHK-1', 'branch_type' => 'main', 'operating_status' => 'active']);
        $branchB = Branch::create(['company_id' => $companyB->id, 'name' => 'Beta HQ', 'code' => 'BET-1', 'branch_type' => 'main', 'operating_status' => 'active']);

        $accMgr = User::factory()->create(['company_id' => $companyA->id, 'primary_branch_id' => $branchA->id]);
        $accMgr->assignRole('Accounts Manager');

        $companyAdminA = User::factory()->create(['company_id' => $companyA->id, 'primary_branch_id' => $branchA->id]);
        $companyAdminA->assignRole('Company Admin');

        $companyAdminB = User::factory()->create(['company_id' => $companyB->id, 'primary_branch_id' => $branchB->id]);
        $companyAdminB->assignRole('Company Admin');

        $branchMgr = User::factory()->create(['company_id' => $companyA->id, 'primary_branch_id' => $branchA->id]);
        $branchMgr->assignRole('Branch Manager');
        $branchMgr->branches()->syncWithoutDetaching([$branchA->id => ['is_primary' => true, 'can_access_financials' => true]]);

        $rider = User::factory()->create(['company_id' => $companyA->id, 'primary_branch_id' => $branchA->id]);
        $rider->assignRole('Delivery Man');

        $merchantUser = User::factory()->create(['company_id' => $companyA->id, 'primary_branch_id' => $branchA->id, 'user_type' => 'merchant']);
        $merchantUser->assignRole('Merchant');

        $merchant = Merchant::create([
            'company_id' => $companyA->id,
            'assigned_branch_id' => $branchA->id,
            'user_id' => $merchantUser->id,
            'merchant_code' => 'MRC-GL01',
            'business_name' => 'Ledger Merchant BD',
            'owner_name' => 'Owner GL',
            'business_type' => 'ecommerce',
            'phone' => '01744000001',
            'email' => 'gl@merchant.test',
            'address' => 'Banani, Dhaka',
            'default_inside_city_charge' => '100.00',
            'cod_charge_percent' => '1.00',
            'status' => 'active',
        ]);

        return compact('companyA', 'companyB', 'branchA', 'branchB', 'accMgr', 'companyAdminA', 'companyAdminB', 'branchMgr', 'rider', 'merchantUser', 'merchant');
    }

    public function test_delivery_deposit_and_settlement_auto_post_balanced_journals_separating_cod_liability_from_revenue(): void
    {
        $env = $this->seedEnvironment();

        /** @var ParcelBookingService $booking */
        $booking = app(ParcelBookingService::class);
        /** @var ParcelStateMachine $fsm */
        $fsm = app(ParcelStateMachine::class);
        /** @var DeliveryService $delivery */
        $delivery = app(DeliveryService::class);
        /** @var CodReconciliationService $codService */
        $codService = app(CodReconciliationService::class);
        /** @var SettlementService $settlementService */
        $settlementService = app(SettlementService::class);
        /** @var AccountingService $accounting */
        $accounting = app(AccountingService::class);

        $parcel = $booking->book([
            'company_id' => $env['companyA']->id,
            'origin_branch_id' => $env['branchA']->id,
            'destination_branch_id' => $env['branchA']->id,
            'merchant_id' => $env['merchant']->id,
            'sender_name' => $env['merchant']->business_name,
            'sender_phone' => $env['merchant']->phone,
            'sender_address' => $env['merchant']->address,
            'receiver_name' => 'Customer GL',
            'receiver_phone' => '01844000001',
            'receiver_address' => 'Uttara',
            'product_description' => 'Shoes',
            'weight_kg' => 1.0,
            'payment_type' => 'cod',
            'cod_amount' => '2000.00',
        ], $env['branchMgr']);

        $fsm->transition($parcel, 'Received at Origin Branch', $env['branchMgr'], ['branch_id' => $env['branchA']->id]);
        $assigned = $delivery->assign($parcel->fresh(), $env['rider'], $env['branchMgr']);
        $delivery->markOutForDelivery($assigned['assignment'], $env['rider']);
        $delivery->confirmDelivery($assigned['assignment'], $env['rider'], [
            'outcome' => 'delivered',
            'receiver_name' => 'Customer GL',
            'otp' => $assigned['otp'],
            'idempotency_key' => (string) Str::uuid(),
        ]);

        // After delivery:
        // Assets (1010 Cash with Rider) = 2000.00
        // Liabilities (2010 COD Payable to Merchants) = 1880.00
        // Revenue (4010 Delivery 100 + 4020 COD Fee 20) = 120.00 (NEVER 2000 pass-through COD!)
        $today = now()->toDateString();
        $tb1 = $accounting->trialBalance($env['companyA']->id, $today);
        $pnl1 = $accounting->profitAndLoss($env['companyA']->id, now()->startOfMonth()->toDateString(), $today);
        $bs1 = $accounting->balanceSheet($env['companyA']->id, $today);

        $this->assertTrue($tb1['is_balanced']);
        $this->assertTrue($bs1['is_balanced']);
        $this->assertSame('120.00', $pnl1['total_income']);
        $this->assertSame('120.00', $pnl1['net_profit']);
        $this->assertSame('2000.00', $bs1['total_assets']);
        $this->assertSame('1880.00', $bs1['total_liabilities']);

        // Dashboard reflects live Delivery Revenue = 120.00
        /** @var DashboardQueryService $dashSvc */
        $dashSvc = app(DashboardQueryService::class);
        $filters = $dashSvc->resolveFilters($env['companyAdminA'], ['date_preset' => 'this_month']);
        $dash = $dashSvc->getDashboardData($env['companyAdminA'], $filters);
        $this->assertSame('120.00', $dash['kpis']['total_delivery_revenue']);

        // Step 2: Deposit & Verify with 50.00 shortage (1950.00 received at branch)
        $cod = CodCollection::query()->where('parcel_id', $parcel->id)->firstOrFail();
        $deposit = $codService->submitDeposit($env['rider'], $env['branchA']->id, [$cod->id], '2000.00', 'SLIP-1');
        $codService->verifyDeposit($deposit, $env['branchMgr'], '1950.00', true, '50 shortage verified');

        $bs2 = $accounting->balanceSheet($env['companyA']->id, $today);
        $pnl2 = $accounting->profitAndLoss($env['companyA']->id, now()->startOfMonth()->toDateString(), $today);
        $this->assertTrue($bs2['is_balanced']);
        $this->assertSame('1950.00', $bs2['total_assets']);
        $this->assertSame('50.00', $pnl2['total_expense']);
        $this->assertSame('70.00', $pnl2['net_profit']);

        // Step 3: Settle & Pay 1880.00 to Merchant -> Clears Liability 2010
        $stl = $settlementService->createSettlement($env['merchant'], [$parcel->id], $env['accMgr']);
        $settlementService->approve($stl, $env['accMgr']);
        $settlementService->recordPayment($stl, $env['accMgr'], [
            'amount' => '1880.00',
            'payment_method' => 'bkash',
            'payment_reference' => 'TRX-STL-1',
        ]);

        $bs3 = $accounting->balanceSheet($env['companyA']->id, $today);
        $this->assertTrue($bs3['is_balanced']);
        $this->assertSame('0.00', $bs3['total_liabilities']);
        $this->assertSame('70.00', $bs3['total_assets']);
    }

    public function test_unbalanced_journal_rejected_and_posted_journal_immutability_and_reversal_work(): void
    {
        $env = $this->seedEnvironment();
        /** @var AccountingService $accounting */
        $accounting = app(AccountingService::class);
        $accounts = $accounting->ensureChartInitialized($env['companyA']->id);

        $accSession = ['2fa_verified_user_id' => $env['accMgr']->id];

        // Unbalanced journal must fail
        $this->actingAs($env['accMgr'])->withSession($accSession)->post(route('accounting.journals.store'), [
            'voucher_type' => 'journal',
            'entry_date' => now()->toDateString(),
            'description' => 'Unbalanced test',
            'lines' => [
                ['account_id' => $accounts['5020']->id, 'debit_amount' => 500, 'credit_amount' => 0],
                ['account_id' => $accounts['1020']->id, 'debit_amount' => 0, 'credit_amount' => 400],
            ],
        ])->assertSessionHasErrors('accounting');

        $this->assertCount(0, JournalEntry::all());

        // Direct income & expense recording creates Income/Expense + balanced Journal
        $this->actingAs($env['accMgr'])->withSession($accSession)->post(route('accounting.incomes.store'), [
            'category' => 'other',
            'income_date' => now()->toDateString(),
            'amount' => 300,
            'description' => 'Warehouse space sublease',
            'idempotency_key' => (string) Str::uuid(),
        ])->assertRedirect();

        $this->actingAs($env['accMgr'])->withSession($accSession)->post(route('accounting.expenses.store'), [
            'category' => 'fuel',
            'expense_date' => now()->toDateString(),
            'amount' => 200,
            'description' => 'Van diesel refill',
            'idempotency_key' => (string) Str::uuid(),
        ])->assertRedirect();

        $this->assertCount(1, Income::all());
        $exp = Expense::query()->firstOrFail();
        $expJournal = $exp->journalEntry;
        $this->assertSame('posted', $expJournal->status);
        $this->assertSame('200.00', $expJournal->total_debit);

        // Reverse expense journal cleanly without mutating or deleting history
        $this->actingAs($env['accMgr'])->withSession($accSession)->post(route('accounting.journals.reverse', $expJournal), [
            'reason' => 'Duplicate diesel bill',
        ])->assertRedirect();

        $this->assertSame('reversed', $expJournal->fresh()->status);
        $pnl = $accounting->profitAndLoss($env['companyA']->id, now()->startOfMonth()->toDateString(), now()->toDateString());
        $this->assertSame('300.00', $pnl['total_income']);
        $this->assertSame('0.00', $pnl['total_expense']);

        // Posted journal immutability enforcement
        $this->expectException(\LogicException::class);
        $expJournal->fresh()->lines()->firstOrFail()->delete();
    }

    public function test_locked_accounting_period_blocks_posting_until_unlocked(): void
    {
        $env = $this->seedEnvironment();
        /** @var AccountingService $accounting */
        $accounting = app(AccountingService::class);
        $accounts = $accounting->ensureChartInitialized($env['companyA']->id);
        $period = AccountingPeriod::query()->where('company_id', $env['companyA']->id)->firstOrFail();

        $accSession = ['2fa_verified_user_id' => $env['accMgr']->id];

        // Lock current month period
        $this->actingAs($env['accMgr'])->withSession($accSession)->post(route('accounting.periods.toggle-lock', $period))->assertRedirect();
        $this->assertTrue($period->fresh()->is_locked);

        // Attempt posting inside locked period -> blocked
        $this->actingAs($env['accMgr'])->withSession($accSession)->post(route('accounting.journals.store'), [
            'voucher_type' => 'payment',
            'entry_date' => now()->toDateString(),
            'description' => 'Blocked locked period entry',
            'lines' => [
                ['account_id' => $accounts['5020']->id, 'debit_amount' => 150, 'credit_amount' => 0],
                ['account_id' => $accounts['1020']->id, 'debit_amount' => 0, 'credit_amount' => 150],
            ],
        ])->assertSessionHasErrors('accounting');

        // Unlock -> succeeds
        $this->actingAs($env['accMgr'])->withSession($accSession)->post(route('accounting.periods.toggle-lock', $period))->assertRedirect();
        $this->actingAs($env['accMgr'])->withSession($accSession)->post(route('accounting.journals.store'), [
            'voucher_type' => 'payment',
            'entry_date' => now()->toDateString(),
            'description' => 'Allowed unlocked period entry',
            'lines' => [
                ['account_id' => $accounts['5020']->id, 'debit_amount' => 150, 'credit_amount' => 0],
                ['account_id' => $accounts['1020']->id, 'debit_amount' => 0, 'credit_amount' => 150],
            ],
        ])->assertRedirect();

        $this->assertCount(1, JournalEntry::all());
    }

    public function test_accounting_rbac_and_cross_company_isolation(): void
    {
        $env = $this->seedEnvironment();
        /** @var AccountingService $accounting */
        $accounting = app(AccountingService::class);
        $accounts = $accounting->ensureChartInitialized($env['companyA']->id);
        $periodA = AccountingPeriod::query()->where('company_id', $env['companyA']->id)->firstOrFail();
        $jnlA = $accounting->postJournal([
            'company_id' => $env['companyA']->id,
            'voucher_type' => 'journal',
            'entry_date' => now()->toDateString(),
            'description' => 'Company A capital injection',
        ], [
            ['account_id' => $accounts['1030']->id, 'debit_amount' => '5000.00', 'credit_amount' => '0.00'],
            ['account_id' => $accounts['3010']->id, 'debit_amount' => '0.00', 'credit_amount' => '5000.00'],
        ], $env['companyAdminA']);

        // Accounts Manager & Company Admin A see dashboard, accounts, reports
        $this->actingAs($env['accMgr'])->withSession(['2fa_verified_user_id' => $env['accMgr']->id])->get(route('accounting.index'))->assertOk();
        $this->actingAs($env['accMgr'])->withSession(['2fa_verified_user_id' => $env['accMgr']->id])->get(route('accounting.reports'))->assertOk()->assertSee('Balanced (Dr = Cr)');

        // Delivery Man, Branch Manager, Merchant blocked from Accounting
        $this->actingAs($env['rider'])->withSession(['2fa_verified_user_id' => $env['rider']->id])->get(route('accounting.index'))->assertForbidden();
        $this->actingAs($env['branchMgr'])->withSession(['2fa_verified_user_id' => $env['branchMgr']->id])->get(route('accounting.index'))->assertForbidden();
        $this->actingAs($env['merchantUser'])->withSession(['2fa_verified_user_id' => $env['merchantUser']->id])->get(route('accounting.reports'))->assertForbidden();

        // Company Admin B strictly isolated from Company A accounts, journals, reversals, and period locks
        $bSess = ['2fa_verified_user_id' => $env['companyAdminB']->id];
        $this->actingAs($env['companyAdminB'])->withSession($bSess)->get(route('accounting.accounts.show', $accounts['1030']))->assertForbidden();
        $this->actingAs($env['companyAdminB'])->withSession($bSess)->get(route('accounting.journals.show', $jnlA))->assertForbidden();
        $this->actingAs($env['companyAdminB'])->withSession($bSess)->post(route('accounting.journals.reverse', $jnlA), ['reason' => 'Probe'])->assertForbidden();
        $this->actingAs($env['companyAdminB'])->withSession($bSess)->post(route('accounting.periods.toggle-lock', $periodA))->assertForbidden();
    }
}
