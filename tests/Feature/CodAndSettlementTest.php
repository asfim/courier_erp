<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Cod\Models\BranchCashDeposit;
use App\Modules\Cod\Models\CodCollection;
use App\Modules\Delivery\Models\DeliveryCollection;
use App\Modules\Delivery\Services\DeliveryService;
use App\Modules\Merchant\Models\Merchant;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Company;
use App\Modules\Parcel\Models\Parcel;
use App\Modules\Parcel\Services\ParcelBookingService;
use App\Modules\Parcel\Services\ParcelStateMachine;
use App\Modules\Settlement\Models\MerchantSettlement;
use App\Modules\Settlement\Models\MerchantWallet;
use App\Modules\Settlement\Models\MerchantWalletTransaction;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class CodAndSettlementTest extends TestCase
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
        $companyA = Company::create(['name' => 'Alpha Logistics', 'code' => 'ALP', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'status' => 'active']);
        $companyB = Company::create(['name' => 'Beta Logistics', 'code' => 'BET', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'status' => 'active']);

        $branchA = Branch::create(['company_id' => $companyA->id, 'name' => 'Dhaka HQ', 'code' => 'DHK-HQ', 'branch_type' => 'main', 'operating_status' => 'active']);
        $branchB = Branch::create(['company_id' => $companyB->id, 'name' => 'Beta HQ', 'code' => 'BET-HQ', 'branch_type' => 'main', 'operating_status' => 'active']);

        $branchMgr = User::factory()->create(['company_id' => $companyA->id, 'primary_branch_id' => $branchA->id]);
        $branchMgr->assignRole('Branch Manager');
        $branchMgr->branches()->syncWithoutDetaching([$branchA->id => ['is_primary' => true, 'can_access_financials' => true]]);

        $accountsMgr = User::factory()->create(['company_id' => $companyA->id, 'primary_branch_id' => $branchA->id]);
        $accountsMgr->assignRole('Accounts Manager');

        $accountsMgrB = User::factory()->create(['company_id' => $companyB->id, 'primary_branch_id' => $branchB->id]);
        $accountsMgrB->assignRole('Accounts Manager');

        $rider = User::factory()->create(['company_id' => $companyA->id, 'primary_branch_id' => $branchA->id]);
        $rider->assignRole('Delivery Man');

        $merchantUserA = User::factory()->create(['company_id' => $companyA->id, 'primary_branch_id' => $branchA->id, 'user_type' => 'merchant']);
        $merchantUserA->assignRole('Merchant');

        $merchantA = Merchant::create([
            'company_id' => $companyA->id,
            'assigned_branch_id' => $branchA->id,
            'user_id' => $merchantUserA->id,
            'merchant_code' => 'MRC-A001',
            'business_name' => 'Merchant Alpha Shop',
            'owner_name' => 'Alpha Owner',
            'business_type' => 'ecommerce',
            'phone' => '01711000001',
            'email' => 'alpha@merchant.test',
            'address' => 'Banani, Dhaka',
            'mobile_banking_provider' => 'bkash',
            'mobile_banking_number' => '01711000001',
            'settlement_cycle' => 'weekly',
            'default_inside_city_charge' => '100.00',
            'cod_charge_percent' => '1.00',
            'status' => 'active',
        ]);

        $merchantUserOther = User::factory()->create(['company_id' => $companyA->id, 'primary_branch_id' => $branchA->id, 'user_type' => 'merchant']);
        $merchantUserOther->assignRole('Merchant');

        $merchantOther = Merchant::create([
            'company_id' => $companyA->id,
            'assigned_branch_id' => $branchA->id,
            'user_id' => $merchantUserOther->id,
            'merchant_code' => 'MRC-A002',
            'business_name' => 'Other Merchant',
            'owner_name' => 'Other Owner',
            'business_type' => 'retail',
            'phone' => '01711000002',
            'email' => 'other@merchant.test',
            'address' => 'Dhanmondi, Dhaka',
            'mobile_banking_provider' => 'nagad',
            'mobile_banking_number' => '01711000002',
            'settlement_cycle' => 'weekly',
            'default_inside_city_charge' => '100.00',
            'cod_charge_percent' => '1.00',
            'status' => 'active',
        ]);

        return compact(
            'companyA',
            'companyB',
            'branchA',
            'branchB',
            'branchMgr',
            'accountsMgr',
            'accountsMgrB',
            'rider',
            'merchantUserA',
            'merchantA',
            'merchantUserOther',
            'merchantOther',
        );
    }

    private function deliverCodParcel(array $env, string $codAmount): Parcel
    {
        /** @var ParcelBookingService $booking */
        $booking = app(ParcelBookingService::class);
        /** @var ParcelStateMachine $fsm */
        $fsm = app(ParcelStateMachine::class);
        /** @var DeliveryService $delivery */
        $delivery = app(DeliveryService::class);

        $parcel = $booking->book([
            'company_id' => $env['companyA']->id,
            'origin_branch_id' => $env['branchA']->id,
            'destination_branch_id' => $env['branchA']->id,
            'merchant_id' => $env['merchantA']->id,
            'sender_name' => $env['merchantA']->business_name,
            'sender_phone' => $env['merchantA']->phone,
            'sender_address' => $env['merchantA']->address,
            'receiver_name' => 'Customer '.Str::random(4),
            'receiver_phone' => '018'.random_int(10000000, 99999999),
            'receiver_address' => 'Uttara, Dhaka',
            'product_description' => 'Order Item',
            'weight_kg' => 1.0,
            'payment_type' => 'cod',
            'cod_amount' => $codAmount,
        ], $env['branchMgr']);

        $fsm->transition($parcel, 'Received at Origin Branch', $env['branchMgr'], ['branch_id' => $env['branchA']->id]);
        $assigned = $delivery->assign($parcel->fresh(), $env['rider'], $env['branchMgr']);
        $assignment = $assigned['assignment'];
        $delivery->markOutForDelivery($assignment, $env['rider']);

        $this->actingAs($env['rider'])
            ->withSession(['2fa_verified_user_id' => $env['rider']->id])
            ->post(route('deliveries.confirm', $assignment), [
                'outcome' => 'delivered',
                'receiver_name' => 'Customer Self',
                'receiver_relation' => 'Self',
                'otp' => $assigned['otp'],
                'idempotency_key' => (string) Str::uuid(),
            ])
            ->assertRedirect(route('deliveries.show', $assignment));

        return $parcel->fresh(['charge', 'deliveryCollections']);
    }

    public function test_delivery_records_cod_collection_and_exact_immutable_wallet_ledger(): void
    {
        $env = $this->seedEnvironment();
        $parcel = $this->deliverCodParcel($env, '2000.00');

        // 2000 COD - 100 delivery - 20 COD charge (1%) = 1880.00 net merchant wallet balance
        $cod = CodCollection::query()->where('parcel_id', $parcel->id)->firstOrFail();
        $this->assertSame('2000.00', $cod->expected_amount);
        $this->assertSame('2000.00', $cod->collected_amount);
        $this->assertSame('pending_deposit', $cod->reconciliation_status);
        $this->assertSame($env['rider']->id, $cod->delivery_agent_id);

        $wallet = MerchantWallet::query()->where('merchant_id', $env['merchantA']->id)->firstOrFail();
        $this->assertSame('2000.00', $wallet->total_cod_credited);
        $this->assertSame('120.00', $wallet->total_charges_debited);
        $this->assertSame('1880.00', $wallet->available_balance);
        $this->assertSame('0.00', $wallet->pending_settlement_balance);

        $txs = MerchantWalletTransaction::query()->where('merchant_wallet_id', $wallet->id)->orderBy('id')->get();
        $this->assertCount(3, $txs);
        $this->assertSame('cod_receivable', $txs[0]->transaction_type);
        $this->assertSame('2000.00', $txs[0]->balance_after);
        $this->assertSame('delivery_charge', $txs[1]->transaction_type);
        $this->assertSame('1900.00', $txs[1]->balance_after);
        $this->assertSame('cod_charge', $txs[2]->transaction_type);
        $this->assertSame('1880.00', $txs[2]->balance_after);

        // Idempotent guard on repeated COD posting
        app(\App\Modules\Cod\Services\CodReconciliationService::class)->recordFromDelivery(
            $parcel,
            $parcel->deliveryAssignments()->firstOrFail(),
            $parcel->deliveryCollections()->first(),
            $env['rider'],
        );
        $this->assertCount(1, CodCollection::query()->where('parcel_id', $parcel->id)->get());
        $this->assertSame('1880.00', $wallet->fresh()->available_balance);

        // Wallet ledger immutability enforcement
        $this->expectException(\LogicException::class);
        $txs[0]->update(['amount' => '9999.00']);
    }

    public function test_cash_deposit_workflow_idempotency_rejection_verification_and_cod_adjustments(): void
    {
        $env = $this->seedEnvironment();
        $parcel = $this->deliverCodParcel($env, '2000.00');
        $cod = CodCollection::query()->where('parcel_id', $parcel->id)->firstOrFail();

        $riderSession = ['2fa_verified_user_id' => $env['rider']->id];
        $mgrSession = ['2fa_verified_user_id' => $env['branchMgr']->id];
        $accSession = ['2fa_verified_user_id' => $env['accountsMgr']->id];

        // Delivery man sees 2,000.00 Cash Due before submission
        $dashBefore = $this->actingAs($env['rider'])->withSession($riderSession)->get(route('dashboard'));
        $dashBefore->assertOk()->assertSee('Cash Due');
        $this->assertSame('0.00', $dashBefore->viewData('data')['delivery_man_stats']['cash_submitted']);
        $this->assertSame('2000.00', $dashBefore->viewData('data')['delivery_man_stats']['cash_due']);

        $this->actingAs($env['rider'])->withSession($riderSession)->get(route('cod.deposits'))->assertOk();

        // Idempotent deposit submission
        $idem = (string) Str::uuid();
        $this->actingAs($env['rider'])->withSession($riderSession)->post(route('cod.deposits.store'), [
            'branch_id' => $env['branchA']->id,
            'cod_collection_ids' => [$cod->id],
            'declared_amount' => '2000.00',
            'payment_reference' => 'CASH-SLIP-101',
            'idempotency_key' => $idem,
        ])->assertRedirect();

        $this->actingAs($env['rider'])->withSession($riderSession)->post(route('cod.deposits.store'), [
            'branch_id' => $env['branchA']->id,
            'cod_collection_ids' => [$cod->id],
            'declared_amount' => '2000.00',
            'payment_reference' => 'CASH-SLIP-101',
            'idempotency_key' => $idem,
        ])->assertRedirect();

        $this->assertCount(1, BranchCashDeposit::all());
        $deposit = BranchCashDeposit::query()->firstOrFail();
        $this->assertSame('submitted', $deposit->status);
        $this->assertSame('deposited', $cod->fresh()->reconciliation_status);
        $this->assertSame('submitted', DeliveryCollection::query()->firstOrFail()->status);

        // Delivery man dashboard updates to Cash Submitted 2000, Cash Due 0
        $dashAfterSubmit = $this->actingAs($env['rider'])->withSession($riderSession)->get(route('dashboard'));
        $this->assertSame('2000.00', $dashAfterSubmit->viewData('data')['delivery_man_stats']['cash_submitted']);
        $this->assertSame('0.00', $dashAfterSubmit->viewData('data')['delivery_man_stats']['cash_due']);

        // Delivery man cannot self-verify his deposit
        $this->actingAs($env['rider'])->withSession($riderSession)->post(route('cod.deposits.verify', $deposit), [
            'decision' => 'approve',
            'verified_amount' => '2000.00',
        ])->assertForbidden();

        // Branch manager rejects the deposit -> Cash returns to agent pending_deposit / held_by_agent
        $this->actingAs($env['branchMgr'])->withSession($mgrSession)->post(route('cod.deposits.verify', $deposit), [
            'decision' => 'reject',
            'notes' => 'Cash bag torn / recount needed',
        ])->assertRedirect(route('cod.deposits.show', $deposit));

        $this->assertSame('rejected', $deposit->fresh()->status);
        $this->assertSame('pending_deposit', $cod->fresh()->reconciliation_status);
        $this->assertNull($cod->fresh()->branch_cash_deposit_id);
        $this->assertSame('held_by_agent', DeliveryCollection::query()->firstOrFail()->status);

        // Agent resubmits and Branch Manager approves & verifies
        $this->actingAs($env['rider'])->withSession($riderSession)->post(route('cod.deposits.store'), [
            'branch_id' => $env['branchA']->id,
            'cod_collection_ids' => [$cod->id],
            'declared_amount' => '2000.00',
            'payment_reference' => 'CASH-SLIP-102',
            'idempotency_key' => (string) Str::uuid(),
        ])->assertRedirect();

        $deposit2 = BranchCashDeposit::query()->latest('id')->firstOrFail();
        $this->actingAs($env['branchMgr'])->withSession($mgrSession)->post(route('cod.deposits.verify', $deposit2), [
            'decision' => 'approve',
            'verified_amount' => '1950.00',
            'notes' => 'Verified with 50 shortage note',
        ])->assertRedirect(route('cod.deposits.show', $deposit2));

        $deposit2->refresh();
        $this->assertSame('verified', $deposit2->status);
        $this->assertSame('1950.00', $deposit2->verified_amount);
        $this->assertSame('-50.00', $deposit2->discrepancy_amount);
        $this->assertSame('reconciled', $cod->fresh()->reconciliation_status);
        $this->assertSame('verified', DeliveryCollection::query()->firstOrFail()->status);

        // Branch manager cannot adjust COD without cod.approve / cod.settle; Accounts Manager can
        $this->actingAs($env['branchMgr'])->withSession($mgrSession)->post(route('cod.adjust', $cod), [
            'adjustment_type' => 'shortage',
            'amount' => '50.00',
            'reason' => 'Shortage adjustment',
        ])->assertForbidden();

        $this->actingAs($env['accountsMgr'])->withSession($accSession)->post(route('cod.adjust', $cod), [
            'adjustment_type' => 'shortage',
            'amount' => '50.00',
            'reason' => 'Verified short cash on handover',
        ])->assertRedirect();

        $this->assertSame('-50.00', $cod->fresh()->adjusted_amount);
        $this->assertSame('adjusted', $cod->fresh()->reconciliation_status);
    }

    public function test_settlement_lifecycle_overpayment_guard_duplicate_parcel_guard_and_reversal(): void
    {
        $env = $this->seedEnvironment();
        $parcel1 = $this->deliverCodParcel($env, '2000.00'); // net 1880.00
        $parcel2 = $this->deliverCodParcel($env, '1000.00'); // 1000 - 100 - 10 = net 890.00

        $accSession = ['2fa_verified_user_id' => $env['accountsMgr']->id];
        $mrcSession = ['2fa_verified_user_id' => $env['merchantUserA']->id];

        $wallet = MerchantWallet::query()->where('merchant_id', $env['merchantA']->id)->firstOrFail();
        $this->assertSame('2770.00', $wallet->available_balance);

        // Over-balance adjustment / negative net or exceeding wallet balance is blocked
        $this->actingAs($env['accountsMgr'])->withSession($accSession)->post(route('settlements.store'), [
            'merchant_id' => $env['merchantA']->id,
            'parcel_ids' => [$parcel1->id],
            'adjustments' => '2000.00',
            'idempotency_key' => (string) Str::uuid(),
        ])->assertSessionHasErrors('settlement');

        $this->assertCount(0, MerchantSettlement::all());

        // Create Settlement A for parcel1 (1880.00)
        $this->actingAs($env['accountsMgr'])->withSession($accSession)->post(route('settlements.store'), [
            'merchant_id' => $env['merchantA']->id,
            'parcel_ids' => [$parcel1->id],
            'cycle' => 'weekly',
            'payment_method' => 'bkash',
            'idempotency_key' => (string) Str::uuid(),
        ])->assertRedirect();

        $stlA = MerchantSettlement::query()->firstOrFail();
        $this->assertSame('1880.00', $stlA->net_payable);
        $this->assertSame('1880.00', $stlA->remaining_amount);
        $this->assertSame('pending_approval', $stlA->status);
        $this->assertSame('890.00', $wallet->fresh()->available_balance);
        $this->assertSame('1880.00', $wallet->fresh()->pending_settlement_balance);

        // Duplicate parcel prevention
        $this->actingAs($env['accountsMgr'])->withSession($accSession)->post(route('settlements.store'), [
            'merchant_id' => $env['merchantA']->id,
            'parcel_ids' => [$parcel1->id],
            'idempotency_key' => (string) Str::uuid(),
        ])->assertSessionHasErrors('settlement');

        // Create Settlement B for parcel2 (890.00) and then Reject -> restores available_balance & frees parcel2
        $this->actingAs($env['accountsMgr'])->withSession($accSession)->post(route('settlements.store'), [
            'merchant_id' => $env['merchantA']->id,
            'parcel_ids' => [$parcel2->id],
            'idempotency_key' => (string) Str::uuid(),
        ])->assertRedirect();

        $stlB = MerchantSettlement::query()->where('id', '!=', $stlA->id)->firstOrFail();
        $this->assertSame('0.00', $wallet->fresh()->available_balance);

        $this->actingAs($env['accountsMgr'])->withSession($accSession)->post(route('settlements.reject', $stlB), [
            'reason' => 'Merchant requested consolidated payout',
        ])->assertRedirect();

        $this->assertSame('rejected', $stlB->fresh()->status);
        $this->assertSame('890.00', $wallet->fresh()->available_balance);
        $this->assertSame('1880.00', $wallet->fresh()->pending_settlement_balance);
        $this->assertTrue(app(\App\Modules\Settlement\Services\SettlementService::class)->eligibleParcels($env['merchantA'])->contains('id', $parcel2->id));

        // Approve Settlement A
        $this->actingAs($env['accountsMgr'])->withSession($accSession)->post(route('settlements.approve', $stlA))->assertRedirect();
        $this->assertSame('approved', $stlA->fresh()->status);

        // Overpayment blocked
        $this->actingAs($env['accountsMgr'])->withSession($accSession)->post(route('settlements.pay', $stlA), [
            'amount' => '1900.00',
            'payment_method' => 'bkash',
            'payment_reference' => 'TRX-OVER',
            'idempotency_key' => (string) Str::uuid(),
        ])->assertSessionHasErrors('settlement');

        // Partial payment (1000.00) -> partially_paid
        $this->actingAs($env['accountsMgr'])->withSession($accSession)->post(route('settlements.pay', $stlA), [
            'amount' => '1000.00',
            'payment_method' => 'bkash',
            'payment_reference' => 'TRX-001',
            'idempotency_key' => (string) Str::uuid(),
        ])->assertRedirect();

        $stlA->refresh();
        $this->assertSame('partially_paid', $stlA->status);
        $this->assertSame('1000.00', $stlA->paid_amount);
        $this->assertSame('880.00', $stlA->remaining_amount);
        $this->assertSame('1000.00', $wallet->fresh()->total_settled);
        $this->assertSame('880.00', $wallet->fresh()->pending_settlement_balance);

        // Final payment (880.00) -> completed
        $this->actingAs($env['accountsMgr'])->withSession($accSession)->post(route('settlements.pay', $stlA), [
            'amount' => '880.00',
            'payment_method' => 'bkash',
            'payment_reference' => 'TRX-002',
            'idempotency_key' => (string) Str::uuid(),
        ])->assertRedirect();

        $stlA->refresh();
        $this->assertSame('completed', $stlA->status);
        $this->assertSame('1880.00', $stlA->paid_amount);
        $this->assertSame('0.00', $stlA->remaining_amount);
        $this->assertSame('1880.00', $wallet->fresh()->total_settled);
        $this->assertSame('0.00', $wallet->fresh()->pending_settlement_balance);
        $this->assertSame('890.00', $wallet->fresh()->available_balance);

        // Merchant views own wallet, settlement, printable statement, and dashboard wallet KPIs
        $this->actingAs($env['merchantUserA'])->withSession($mrcSession)->get(route('settlements.my-wallet'))->assertOk()->assertSee('Immutable Wallet Ledger');
        $this->actingAs($env['merchantUserA'])->withSession($mrcSession)->get(route('settlements.show', $stlA))->assertOk()->assertSee('TRX-001')->assertSee('TRX-002');
        $this->actingAs($env['merchantUserA'])->withSession($mrcSession)->get(route('settlements.statement', $stlA))->assertOk()->assertSee($stlA->settlement_number);
        $this->actingAs($env['merchantUserA'])->withSession($mrcSession)->get(route('dashboard'))->assertOk()->assertSee('Available Wallet');

        // Reverse Settlement A -> payment history preserved, balances restored
        $this->actingAs($env['accountsMgr'])->withSession($accSession)->post(route('settlements.reverse', $stlA), [
            'reason' => 'Dispute hold after bank bounce',
        ])->assertRedirect();

        $stlA->refresh();
        $this->assertSame('reversed', $stlA->status);
        $this->assertCount(2, $stlA->payments);
        $this->assertSame('0.00', $wallet->fresh()->total_settled);
        $this->assertSame('2770.00', $wallet->fresh()->available_balance);
        $this->assertTrue(MerchantWalletTransaction::query()
            ->where('merchant_settlement_id', $stlA->id)
            ->where('transaction_type', 'reversal')
            ->where('direction', 'credit')
            ->where('amount', '1880.00')
            ->exists());
    }

    public function test_strict_role_merchant_and_company_isolation_for_cod_and_settlements(): void
    {
        $env = $this->seedEnvironment();
        $parcel = $this->deliverCodParcel($env, '1500.00');
        $cod = CodCollection::query()->where('parcel_id', $parcel->id)->firstOrFail();

        $accSession = ['2fa_verified_user_id' => $env['accountsMgr']->id];
        $this->actingAs($env['accountsMgr'])->withSession($accSession)->post(route('settlements.store'), [
            'merchant_id' => $env['merchantA']->id,
            'parcel_ids' => [$parcel->id],
            'idempotency_key' => (string) Str::uuid(),
        ])->assertRedirect();
        $stl = MerchantSettlement::query()->firstOrFail();

        // Other Merchant cannot view Merchant A's wallet or settlement
        $otherSession = ['2fa_verified_user_id' => $env['merchantUserOther']->id];
        $this->actingAs($env['merchantUserOther'])->withSession($otherSession)->get(route('settlements.wallet', $env['merchantA']))->assertForbidden();
        $this->actingAs($env['merchantUserOther'])->withSession($otherSession)->get(route('settlements.show', $stl))->assertForbidden();

        // Merchant cannot access internal COD pages or approve/create settlements
        $mrcSession = ['2fa_verified_user_id' => $env['merchantUserA']->id];
        $this->actingAs($env['merchantUserA'])->withSession($mrcSession)->get(route('cod.index'))->assertForbidden();
        $this->actingAs($env['merchantUserA'])->withSession($mrcSession)->get(route('settlements.create'))->assertForbidden();
        $this->actingAs($env['merchantUserA'])->withSession($mrcSession)->post(route('settlements.approve', $stl))->assertForbidden();

        // Delivery Man cannot access Merchant Settlements or My Wallet
        $riderSession = ['2fa_verified_user_id' => $env['rider']->id];
        $this->actingAs($env['rider'])->withSession($riderSession)->get(route('settlements.index'))->assertForbidden();
        $this->actingAs($env['rider'])->withSession($riderSession)->get(route('settlements.my-wallet'))->assertForbidden();

        // Company B Accounts Manager cannot access Company A COD collection, wallet, or settlement
        $accBSession = ['2fa_verified_user_id' => $env['accountsMgrB']->id];
        $this->actingAs($env['accountsMgrB'])->withSession($accBSession)->post(route('cod.adjust', $cod), [
            'adjustment_type' => 'waiver',
            'amount' => '10.00',
            'reason' => 'Cross company probe',
        ])->assertForbidden();
        $this->actingAs($env['accountsMgrB'])->withSession($accBSession)->get(route('settlements.wallet', $env['merchantA']))->assertForbidden();
        $this->actingAs($env['accountsMgrB'])->withSession($accBSession)->get(route('settlements.show', $stl))->assertForbidden();
    }
}
