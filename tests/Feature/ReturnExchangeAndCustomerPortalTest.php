<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\CustomerAddress;
use App\Modules\Customer\Models\CustomerFeedback;
use App\Modules\Delivery\Services\DeliveryService;
use App\Modules\Merchant\Models\Merchant;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Company;
use App\Modules\Parcel\Models\Parcel;
use App\Modules\Parcel\Services\ParcelBookingService;
use App\Modules\Parcel\Services\ParcelStateMachine;
use App\Modules\ReturnExchange\Models\ExchangeOrder;
use App\Modules\ReturnExchange\Models\ReturnRequest;
use App\Modules\Settlement\Models\MerchantWallet;
use App\Modules\Settlement\Models\MerchantWalletTransaction;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ReturnExchangeAndCustomerPortalTest extends TestCase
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

        $branchA = Branch::create(['company_id' => $companyA->id, 'name' => 'Dhaka Main', 'code' => 'DHK-M', 'branch_type' => 'main', 'operating_status' => 'active']);
        $branchB = Branch::create(['company_id' => $companyB->id, 'name' => 'Beta Main', 'code' => 'BET-M', 'branch_type' => 'main', 'operating_status' => 'active']);

        $branchMgr = User::factory()->create(['company_id' => $companyA->id, 'primary_branch_id' => $branchA->id]);
        $branchMgr->assignRole('Branch Manager');
        $branchMgr->branches()->syncWithoutDetaching([$branchA->id => ['is_primary' => true, 'can_access_financials' => true]]);

        $supportAgent = User::factory()->create(['company_id' => $companyA->id, 'primary_branch_id' => $branchA->id]);
        $supportAgent->assignRole('Support Agent');

        $adminB = User::factory()->create(['company_id' => $companyB->id, 'primary_branch_id' => $branchB->id]);
        $adminB->assignRole('Company Admin');

        $rider = User::factory()->create(['company_id' => $companyA->id, 'primary_branch_id' => $branchA->id]);
        $rider->assignRole('Delivery Man');

        $merchantUserA = User::factory()->create(['company_id' => $companyA->id, 'primary_branch_id' => $branchA->id, 'user_type' => 'merchant']);
        $merchantUserA->assignRole('Merchant');

        $merchantA = Merchant::create([
            'company_id' => $companyA->id,
            'assigned_branch_id' => $branchA->id,
            'user_id' => $merchantUserA->id,
            'merchant_code' => 'MRC-R001',
            'business_name' => 'Fashion Loft BD',
            'owner_name' => 'Loft Owner',
            'business_type' => 'fashion',
            'phone' => '01733000001',
            'email' => 'loft@test.local',
            'address' => 'Banani, Dhaka',
            'default_inside_city_charge' => '100.00',
            'cod_charge_percent' => '1.00',
            'return_charge_percent' => '50.00',
            'status' => 'active',
        ]);

        $merchantUserOther = User::factory()->create(['company_id' => $companyA->id, 'primary_branch_id' => $branchA->id, 'user_type' => 'merchant']);
        $merchantUserOther->assignRole('Merchant');

        $merchantOther = Merchant::create([
            'company_id' => $companyA->id,
            'assigned_branch_id' => $branchA->id,
            'user_id' => $merchantUserOther->id,
            'merchant_code' => 'MRC-R002',
            'business_name' => 'Other Shop',
            'owner_name' => 'Other Owner',
            'business_type' => 'retail',
            'phone' => '01733000002',
            'email' => 'other@test.local',
            'address' => 'Uttara, Dhaka',
            'status' => 'active',
        ]);

        $customerUser = User::factory()->create([
            'company_id' => $companyA->id,
            'primary_branch_id' => $branchA->id,
            'user_type' => 'customer',
            'phone' => '01855000001',
            'name' => 'Nadia Customer',
        ]);
        $customerUser->assignRole('Customer');

        $otherCustomerUser = User::factory()->create([
            'company_id' => $companyA->id,
            'primary_branch_id' => $branchA->id,
            'user_type' => 'customer',
            'phone' => '01855000099',
        ]);
        $otherCustomerUser->assignRole('Customer');

        return compact(
            'companyA',
            'companyB',
            'branchA',
            'branchB',
            'branchMgr',
            'supportAgent',
            'adminB',
            'rider',
            'merchantUserA',
            'merchantA',
            'merchantUserOther',
            'merchantOther',
            'customerUser',
            'otherCustomerUser',
        );
    }

    private function bookAndProgressParcel(array $env, string $codAmount, string $receiverPhone, bool $deliver = true): Parcel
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
            'receiver_name' => 'Nadia Customer',
            'receiver_phone' => $receiverPhone,
            'receiver_address' => 'House 9, Dhanmondi, Dhaka',
            'product_description' => 'Winter Jacket',
            'weight_kg' => 1.0,
            'payment_type' => 'cod',
            'cod_amount' => $codAmount,
        ], $env['branchMgr']);

        $fsm->transition($parcel, 'Received at Origin Branch', $env['branchMgr'], ['branch_id' => $env['branchA']->id]);
        $assigned = $delivery->assign($parcel->fresh(), $env['rider'], $env['branchMgr']);
        $assignment = $assigned['assignment'];
        $delivery->markOutForDelivery($assignment, $env['rider']);

        if ($deliver) {
            $delivery->confirmDelivery($assignment, $env['rider'], [
                'outcome' => 'delivered',
                'receiver_name' => 'Nadia',
                'otp' => $assigned['otp'],
                'idempotency_key' => (string) Str::uuid(),
            ]);
        } else {
            $delivery->markFailed($assignment, $env['rider'], [
                'failed_reason' => 'Customer Refused',
                'remarks' => 'Customer declined package at doorstep',
            ]);
        }

        return $parcel->fresh(['charge', 'customer']);
    }

    public function test_full_return_workflow_updates_parcel_lifecycle_and_debits_return_charge_from_merchant_wallet(): void
    {
        $env = $this->seedEnvironment();

        // Parcel 1 delivered -> merchant wallet available_balance = 1880.00
        $this->bookAndProgressParcel($env, '2000.00', '01855000010', true);
        // Parcel 2 failed delivery -> eligible for Return to Merchant (50% of 100 = 50.00 return charge)
        $failedParcel = $this->bookAndProgressParcel($env, '1000.00', '01855000001', false);

        $mrcSession = ['2fa_verified_user_id' => $env['merchantUserA']->id];
        $mgrSession = ['2fa_verified_user_id' => $env['branchMgr']->id];

        // Request return idempotently
        $idem = (string) Str::uuid();
        $this->actingAs($env['merchantUserA'])->withSession($mrcSession)->post(route('returns.store'), [
            'parcel_id' => $failedParcel->id,
            'return_type' => 'failed_delivery_rtm',
            'reason_code' => 'customer_refused',
            'reason_details' => 'Buyer refused doorstep delivery',
            'idempotency_key' => $idem,
        ])->assertRedirect();

        $this->actingAs($env['merchantUserA'])->withSession($mrcSession)->post(route('returns.store'), [
            'parcel_id' => $failedParcel->id,
            'return_type' => 'failed_delivery_rtm',
            'reason_code' => 'customer_refused',
            'idempotency_key' => $idem,
        ])->assertRedirect();

        $this->assertCount(1, ReturnRequest::all());
        $ret = ReturnRequest::query()->firstOrFail();
        $this->assertSame('50.00', $ret->return_charge);
        $this->assertSame('requested', $ret->status);
        $this->assertSame('Return Requested', $failedParcel->fresh()->current_status);

        // Duplicate return request with new key blocked
        $this->actingAs($env['merchantUserA'])->withSession($mrcSession)->post(route('returns.store'), [
            'parcel_id' => $failedParcel->id,
            'return_type' => 'full_return',
            'reason_code' => 'other',
            'idempotency_key' => (string) Str::uuid(),
        ])->assertSessionHasErrors('return');

        // Approve -> Dispatch -> Branch Receive -> Complete RTM
        $this->actingAs($env['branchMgr'])->withSession($mgrSession)->post(route('returns.approve', $ret), [
            'assigned_agent_id' => $env['rider']->id,
        ])->assertRedirect();
        $this->assertSame('approved', $ret->fresh()->status);

        $this->actingAs($env['branchMgr'])->withSession($mgrSession)->post(route('returns.dispatch', $ret))->assertRedirect();
        $this->assertSame('in_transit', $ret->fresh()->status);
        $this->assertSame('Return in Transit', $failedParcel->fresh()->current_status);

        $this->actingAs($env['branchMgr'])->withSession($mgrSession)->post(route('returns.receive-branch', $ret))->assertRedirect();
        $this->assertSame('returned_to_branch', $ret->fresh()->status);

        $this->actingAs($env['branchMgr'])->withSession($mgrSession)->post(route('returns.complete', $ret))->assertRedirect();

        $ret->refresh();
        $this->assertSame('returned_to_merchant', $ret->status);
        $this->assertTrue($ret->charge_charged_to_wallet);
        $this->assertSame('Returned to Merchant', $failedParcel->fresh()->current_status);

        // Merchant wallet debited 50.00 (1880 - 50 = 1830.00) with immutable return_charge ledger entry
        $wallet = MerchantWallet::query()->where('merchant_id', $env['merchantA']->id)->firstOrFail();
        $this->assertSame('1830.00', $wallet->available_balance);
        $this->assertTrue(MerchantWalletTransaction::query()
            ->where('merchant_id', $env['merchantA']->id)
            ->where('parcel_id', $failedParcel->id)
            ->where('transaction_type', 'return_charge')
            ->where('direction', 'debit')
            ->where('amount', '50.00')
            ->exists());
    }

    public function test_return_rejection_transitions_parcel_to_on_hold(): void
    {
        $env = $this->seedEnvironment();
        $failedParcel = $this->bookAndProgressParcel($env, '900.00', '01855000011', false);

        $mrcSession = ['2fa_verified_user_id' => $env['merchantUserA']->id];
        $mgrSession = ['2fa_verified_user_id' => $env['branchMgr']->id];

        $this->actingAs($env['merchantUserA'])->withSession($mrcSession)->post(route('returns.store'), [
            'parcel_id' => $failedParcel->id,
            'return_type' => 'full_return',
            'reason_code' => 'other',
        ])->assertRedirect();

        $ret = ReturnRequest::query()->firstOrFail();
        $this->actingAs($env['branchMgr'])->withSession($mgrSession)->post(route('returns.reject', $ret), [
            'reason' => 'Customer called to reschedule redelivery',
        ])->assertRedirect();

        $this->assertSame('rejected', $ret->fresh()->status);
        $this->assertSame('On Hold', $failedParcel->fresh()->current_status);
    }

    public function test_exchange_order_generates_linked_replacement_parcel_and_debits_fee(): void
    {
        $env = $this->seedEnvironment();
        $origParcel = $this->bookAndProgressParcel($env, '2000.00', '01855000001', true);

        $mrcSession = ['2fa_verified_user_id' => $env['merchantUserA']->id];
        $mgrSession = ['2fa_verified_user_id' => $env['branchMgr']->id];

        $this->actingAs($env['merchantUserA'])->withSession($mrcSession)->post(route('returns.exchanges.store'), [
            'original_parcel_id' => $origParcel->id,
            'exchange_reason' => 'Wrong color shipped',
            'replacement_description' => 'Winter Jacket Navy Size L',
            'replacement_weight_kg' => 1.2,
            'cod_difference_amount' => '350.00',
            'create_return_request' => '1',
            'idempotency_key' => (string) Str::uuid(),
        ])->assertRedirect();

        $exchange = ExchangeOrder::query()->firstOrFail();
        $this->assertSame('requested', $exchange->status);
        $this->assertNotNull($exchange->return_request_id);

        // Manager approves with 40.00 exchange fee
        $this->actingAs($env['branchMgr'])->withSession($mgrSession)->post(route('returns.exchanges.approve', $exchange), [
            'cod_difference_amount' => '350.00',
            'exchange_charge' => '40.00',
        ])->assertRedirect();

        $exchange->refresh();
        $this->assertSame('replacement_booked', $exchange->status);
        $this->assertNotNull($exchange->replacement_parcel_id);

        $replacement = Parcel::query()->findOrFail($exchange->replacement_parcel_id);
        $this->assertSame('exchange', $replacement->booking_type);
        $this->assertSame($origParcel->id, $replacement->original_parcel_id);
        $this->assertSame('cod', $replacement->payment_type);
        $this->assertSame('350.00', $replacement->cod_amount);

        // Wallet debited 40.00 (1880 - 40 = 1840.00)
        $wallet = MerchantWallet::query()->where('merchant_id', $env['merchantA']->id)->firstOrFail();
        $this->assertSame('1840.00', $wallet->available_balance);

        // Mark completed
        $this->actingAs($env['branchMgr'])->withSession($mgrSession)->post(route('returns.exchanges.complete', $exchange))->assertRedirect();
        $this->assertSame('completed', $exchange->fresh()->status);
    }

    public function test_customer_portal_addresses_feedback_and_strict_cross_tenant_isolation(): void
    {
        $env = $this->seedEnvironment();
        $parcel = $this->bookAndProgressParcel($env, '1200.00', $env['customerUser']->phone, true);

        // Link parcel's customer record directly to customerUser
        $parcel->customer->update(['user_id' => $env['customerUser']->id]);

        $otherParcel = $this->bookAndProgressParcel($env, '900.00', $env['otherCustomerUser']->phone, true);
        $otherParcel->customer->update(['user_id' => $env['otherCustomerUser']->id]);

        $custSession = ['2fa_verified_user_id' => $env['customerUser']->id];
        $otherCustSession = ['2fa_verified_user_id' => $env['otherCustomerUser']->id];
        $mgrSession = ['2fa_verified_user_id' => $env['branchMgr']->id];

        // Customer accesses Customer Portal (200) and cannot access staff Customer Directory (403)
        $this->actingAs($env['customerUser'])->withSession($custSession)->get(route('customer.portal'))->assertOk()->assertSee($parcel->tracking_number);
        $this->actingAs($env['customerUser'])->withSession($custSession)->get(route('customers.index'))->assertForbidden();

        // Address book add & delete
        $this->actingAs($env['customerUser'])->withSession($custSession)->post(route('customer.portal.addresses.store'), [
            'label' => 'Home',
            'recipient_name' => 'Nadia',
            'phone' => '01855000001',
            'address' => 'House 12, Dhanmondi, Dhaka',
            'is_default' => '1',
        ])->assertRedirect();

        $addr = CustomerAddress::query()->firstOrFail();
        $this->actingAs($env['otherCustomerUser'])->withSession($otherCustSession)->delete(route('customer.portal.addresses.destroy', $addr))->assertForbidden();

        // Submit feedback on own parcel; blocked on other customer's parcel
        $this->actingAs($env['customerUser'])->withSession($custSession)->post(route('customer.portal.feedback.store'), [
            'parcel_id' => $otherParcel->id,
            'feedback_type' => 'complaint',
            'rating' => 2,
            'subject' => 'Probe',
            'message' => 'Should fail',
        ])->assertForbidden();

        $this->actingAs($env['customerUser'])->withSession($custSession)->post(route('customer.portal.feedback.store'), [
            'parcel_id' => $parcel->id,
            'feedback_type' => 'complaint',
            'rating' => 2,
            'subject' => 'Packaging slightly torn',
            'message' => 'Box corner was dented upon delivery',
        ])->assertRedirect();

        $feedback = CustomerFeedback::query()->firstOrFail();

        // Branch Manager lacks support.edit/customers.edit -> blocked; Support Agent responds -> Customer sees response
        $this->actingAs($env['branchMgr'])->withSession($mgrSession)->post(route('customer.feedback.respond', $feedback), [
            'status' => 'resolved',
            'admin_response' => 'Unauthorized',
        ])->assertForbidden();

        $this->actingAs($env['supportAgent'])->withSession(['2fa_verified_user_id' => $env['supportAgent']->id])->post(route('customer.feedback.respond', $feedback), [
            'status' => 'resolved',
            'admin_response' => 'We apologize and logged a hub handling review.',
        ])->assertRedirect();

        $this->assertSame('resolved', $feedback->fresh()->status);
        $this->actingAs($env['customerUser'])->withSession($custSession)->get(route('customer.portal'))->assertOk()->assertSee('We apologize and logged a hub handling review.');

        // Customer opens return request on own parcel; Other Customer & Other Merchant & Company B Admin & Rider are isolated
        $this->actingAs($env['customerUser'])->withSession($custSession)->post(route('returns.store'), [
            'parcel_id' => $parcel->id,
            'return_type' => 'partial_return',
            'reason_code' => 'damaged',
        ])->assertRedirect();

        $ret = ReturnRequest::query()->firstOrFail();

        // Customer cannot approve own return
        $this->actingAs($env['customerUser'])->withSession($custSession)->post(route('returns.approve', $ret))->assertForbidden();
        // Other Merchant, Company B Admin, Other Customer, and Delivery Man blocked
        $this->actingAs($env['merchantUserOther'])->withSession(['2fa_verified_user_id' => $env['merchantUserOther']->id])->get(route('returns.show', $ret))->assertForbidden();
        $this->actingAs($env['adminB'])->withSession(['2fa_verified_user_id' => $env['adminB']->id])->get(route('returns.show', $ret))->assertForbidden();
        $this->actingAs($env['adminB'])->withSession(['2fa_verified_user_id' => $env['adminB']->id])->post(route('customer.feedback.respond', $feedback), ['status' => 'resolved', 'admin_response' => 'Cross company'])->assertForbidden();
        $this->actingAs($env['otherCustomerUser'])->withSession($otherCustSession)->get(route('returns.show', $ret))->assertForbidden();
        $this->actingAs($env['rider'])->withSession(['2fa_verified_user_id' => $env['rider']->id])->get(route('returns.index'))->assertForbidden();
    }
}
