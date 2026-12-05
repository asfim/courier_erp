<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Delivery\Services\DeliveryService;
use App\Modules\Merchant\Models\Merchant;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Company;
use App\Modules\Parcel\Models\Parcel;
use App\Modules\Parcel\Services\ParcelStateMachine;
use App\Modules\Pricing\Models\PromoCode;
use App\Modules\Settlement\Models\MerchantWallet;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ParcelCreateEditableAndDynamicAddTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Branch $branch;

    private User $superAdmin;

    private Merchant $merchant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);

        $this->company = Company::create([
            'name' => 'Alpha Express',
            'code' => 'ALP',
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'status' => 'active',
        ]);

        $this->branch = Branch::create([
            'company_id' => $this->company->id,
            'name' => 'Dhaka Main',
            'code' => 'DHK-1',
            'branch_type' => 'main',
            'operating_status' => 'active',
        ]);

        $this->superAdmin = User::factory()->create([
            'company_id' => $this->company->id,
            'primary_branch_id' => $this->branch->id,
        ]);
        $this->superAdmin->assignRole('Super Admin');

        $merchantUser = User::factory()->create([
            'company_id' => $this->company->id,
            'primary_branch_id' => $this->branch->id,
            'user_type' => 'merchant',
        ]);
        $merchantUser->assignRole('Merchant');

        $this->merchant = Merchant::create([
            'company_id' => $this->company->id,
            'assigned_branch_id' => $this->branch->id,
            'user_id' => $merchantUser->id,
            'merchant_code' => 'MRC-00001',
            'business_name' => 'Alpha Store',
            'owner_name' => 'Owner Alpha',
            'phone' => '01711000001',
            'address' => 'Banani, Dhaka',
            'cod_charge_percent' => '1.00',
            'status' => 'active',
        ]);
    }

    public function test_parcels_create_renders_editable_charge_inputs_and_dynamic_quick_add_modals(): void
    {
        $session = ['2fa_verified_user_id' => $this->superAdmin->id];

        $res = $this->actingAs($this->superAdmin)->withSession($session)->get(route('parcels.create'));

        $res->assertOk()
            ->assertSee('name="pricing_zone"', false)
            ->assertSee('name="delivery_charge"', false)
            ->assertSee('name="extra_weight_charge"', false)
            ->assertSee('name="cod_charge"', false)
            ->assertSee('name="surcharges_total"', false)
            ->assertSee('name="discount_amount"', false)
            ->assertSee('name="total_charge"', false)
            ->assertSee('name="merchant_net_payable"', false)
            ->assertSee('id="quickAddCompanyModal"', false)
            ->assertSee('id="quickAddBranchModal"', false)
            ->assertSee('id="quickAddMerchantModal"', false);
    }

    public function test_staff_can_override_all_charge_fields_and_settlement_remains_exact(): void
    {
        $session = ['2fa_verified_user_id' => $this->superAdmin->id];

        $res = $this->actingAs($this->superAdmin)->withSession($session)->post(route('parcels.store'), [
            'company_id' => $this->company->id,
            'origin_branch_id' => $this->branch->id,
            'merchant_id' => $this->merchant->id,
            'parcel_category' => 'regular',
            'booking_type' => 'regular',
            'payment_type' => 'cod',
            'sender_name' => 'Alpha Store',
            'sender_phone' => '01711000001',
            'sender_address' => 'Banani, Dhaka',
            'receiver_name' => 'Customer A',
            'receiver_phone' => '01911000001',
            'receiver_address' => 'Gulshan 2, Dhaka',
            'product_description' => 'Shoes',
            'quantity' => 1,
            'weight_kg' => 2.0,
            'cod_amount' => 1500,
            'charge_form_mode' => 1,
            'manual_charge_fields' => 'pricing_zone,delivery_charge,extra_weight_charge,cod_charge,surcharges_total,discount_amount',
            'pricing_zone' => 'outside_city',
            'delivery_charge' => '110.00',
            'extra_weight_charge' => '25.00',
            'cod_charge' => '15.00',
            'surcharges_total' => '30.00',
            'discount_amount' => '10.00',
            'total_charge' => '999.00', // Not in manual_charge_fields -> recomputed from edited components!
        ]);

        $parcel = Parcel::query()->latest('id')->firstOrFail();
        $res->assertRedirect(route('parcels.show', $parcel));

        $charge = $parcel->charge;
        $this->assertSame('outside_city', $charge->pricing_zone);
        $this->assertSame('110.00', $charge->delivery_charge);
        $this->assertSame('25.00', $charge->extra_weight_charge);
        $this->assertSame('15.00', $charge->cod_charge);
        $this->assertSame('30.00', $charge->fragile_charge);
        $this->assertSame('10.00', $charge->discount_amount);
        // 110 + 25 + 15 + 30 - 10 = 170.00; net = 1500 - 170 = 1330.00
        $this->assertSame('170.00', $charge->total_charge);
        $this->assertSame('1330.00', $charge->merchant_net_payable);

        // Verify delivery settlement & accounting use the exact overridden charges (170.00)
        $fsm = app(ParcelStateMachine::class);
        $delivery = app(DeliveryService::class);
        $rider = User::factory()->create(['company_id' => $this->company->id, 'primary_branch_id' => $this->branch->id]);
        $rider->assignRole('Delivery Man');

        $fsm->transition($parcel, 'Received at Origin Branch', $this->superAdmin, ['branch_id' => $this->branch->id]);
        $assigned = $delivery->assign($parcel->fresh(), $rider, $this->superAdmin);
        $delivery->markOutForDelivery($assigned['assignment'], $rider);

        $this->actingAs($rider)
            ->withSession(['2fa_verified_user_id' => $rider->id])
            ->post(route('deliveries.confirm', $assigned['assignment']), [
                'outcome' => 'delivered',
                'receiver_name' => 'Customer A',
                'receiver_relation' => 'Self',
                'otp' => $assigned['otp'],
                'idempotency_key' => (string) Str::uuid(),
            ])
            ->assertRedirect();

        $wallet = MerchantWallet::query()->where('merchant_id', $this->merchant->id)->firstOrFail();
        $this->assertSame('1500.00', $wallet->total_cod_credited);
        $this->assertSame('170.00', $wallet->total_charges_debited);
        $this->assertSame('1330.00', $wallet->available_balance);
    }

    public function test_direct_total_charge_and_net_payable_overrides_and_promo_no_double_discount(): void
    {
        $session = ['2fa_verified_user_id' => $this->superAdmin->id];

        PromoCode::create([
            'company_id' => $this->company->id,
            'code' => 'FLAT10',
            'title' => 'Flat 10 Off',
            'discount_type' => 'fixed',
            'discount_value' => '10.00',
            'is_active' => true,
        ]);

        // Case 1: Form submits auto discount_amount (10.00) WITHOUT discount_amount in manual_charge_fields -> must NOT double-count promo!
        $this->actingAs($this->superAdmin)->withSession($session)->post(route('parcels.store'), [
            'company_id' => $this->company->id,
            'origin_branch_id' => $this->branch->id,
            'merchant_id' => $this->merchant->id,
            'parcel_category' => 'regular',
            'booking_type' => 'regular',
            'payment_type' => 'cod',
            'sender_name' => 'Alpha Store',
            'sender_phone' => '01711000001',
            'sender_address' => 'Banani',
            'receiver_name' => 'Customer B',
            'receiver_phone' => '01911000002',
            'receiver_address' => 'Dhanmondi',
            'product_description' => 'Book',
            'quantity' => 1,
            'weight_kg' => 1.0,
            'cod_amount' => 1000,
            'promo_code' => 'FLAT10',
            'charge_form_mode' => 1,
            'manual_charge_fields' => '',
            'delivery_charge' => '60.00',
            'cod_charge' => '10.00',
            'discount_amount' => '10.00',
            'total_charge' => '60.00',
        ])->assertRedirect();

        $p1 = Parcel::query()->latest('id')->firstOrFail();
        // 60 + 10 COD - 10 promo = 60.00 (NOT 50.00!)
        $this->assertSame('10.00', $p1->charge->discount_amount);
        $this->assertSame('60.00', $p1->charge->total_charge);
        $this->assertSame('940.00', $p1->charge->merchant_net_payable);

        // Case 2: Staff directly overrides total_charge to 50.00 and merchant_net_payable to 945.00
        $this->actingAs($this->superAdmin)->withSession($session)->post(route('parcels.store'), [
            'company_id' => $this->company->id,
            'origin_branch_id' => $this->branch->id,
            'merchant_id' => $this->merchant->id,
            'parcel_category' => 'regular',
            'booking_type' => 'regular',
            'payment_type' => 'cod',
            'sender_name' => 'Alpha Store',
            'sender_phone' => '01711000001',
            'sender_address' => 'Banani',
            'receiver_name' => 'Customer C',
            'receiver_phone' => '01911000003',
            'receiver_address' => 'Mirpur',
            'product_description' => 'Bag',
            'quantity' => 1,
            'weight_kg' => 1.0,
            'cod_amount' => 1000,
            'charge_form_mode' => 1,
            'manual_charge_fields' => 'total_charge,merchant_net_payable',
            'delivery_charge' => '60.00',
            'cod_charge' => '10.00',
            'discount_amount' => '0.00',
            'total_charge' => '50.00',
            'merchant_net_payable' => '945.00',
        ])->assertRedirect();

        $p2 = Parcel::query()->latest('id')->firstOrFail();
        $this->assertSame('50.00', $p2->charge->total_charge);
        $this->assertSame('20.00', $p2->charge->discount_amount);
        $this->assertSame('945.00', $p2->charge->merchant_net_payable);
    }

    public function test_merchant_portal_user_cannot_override_parcel_charges(): void
    {
        $mUser = $this->merchant->user;
        $session = ['2fa_verified_user_id' => $mUser->id];

        $this->actingAs($mUser)->withSession($session)->post(route('parcels.store'), [
            'parcel_category' => 'regular',
            'booking_type' => 'regular',
            'payment_type' => 'cod',
            'sender_name' => 'Alpha Store',
            'sender_phone' => '01711000001',
            'sender_address' => 'Banani',
            'receiver_name' => 'Customer D',
            'receiver_phone' => '01911000004',
            'receiver_address' => 'Uttara',
            'product_description' => 'Shirt',
            'quantity' => 1,
            'weight_kg' => 1.0,
            'cod_amount' => 1000,
            'charge_form_mode' => 1,
            'manual_charge_fields' => 'delivery_charge,total_charge,discount_amount',
            'delivery_charge' => '0.00',
            'discount_amount' => '100.00',
            'total_charge' => '0.00',
        ])->assertRedirect();

        $parcel = Parcel::query()->latest('id')->firstOrFail();
        $this->assertSame('60.00', $parcel->charge->delivery_charge);
        $this->assertSame('70.00', $parcel->charge->total_charge);
        $this->assertSame('930.00', $parcel->charge->merchant_net_payable);
    }

    public function test_dynamic_json_creation_of_company_origin_destination_branches_and_merchant_and_booking(): void
    {
        $session = ['2fa_verified_user_id' => $this->superAdmin->id];

        // 1. Dynamically create a new Company
        $compRes = $this->actingAs($this->superAdmin)->withSession($session)->postJson(route('companies.store'), [
            'name' => 'Quick Dynamic Courier',
            'code' => 'QDC',
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'status' => 'active',
        ]);
        $compRes->assertCreated()->assertJsonPath('company.code', 'QDC');
        $newCompanyId = (int) $compRes->json('company.id');

        // 2. Dynamically create an Origin Branch under the new company
        $origRes = $this->actingAs($this->superAdmin)->withSession($session)->postJson(route('branches.store'), [
            'company_id' => $newCompanyId,
            'name' => 'QDC Dhaka Hub',
            'code' => 'QDC-DHK',
            'branch_type' => 'main',
            'operating_status' => 'active',
        ]);
        $origRes->assertCreated()->assertJsonPath('branch.company_id', $newCompanyId);
        $originBranchId = (int) $origRes->json('branch.id');

        // 3. Dynamically create a Destination Branch under the new company
        $destRes = $this->actingAs($this->superAdmin)->withSession($session)->postJson(route('branches.store'), [
            'company_id' => $newCompanyId,
            'name' => 'QDC Sylhet Delivery',
            'code' => 'QDC-SYL',
            'branch_type' => 'delivery',
            'operating_status' => 'active',
        ]);
        $destRes->assertCreated()->assertJsonPath('branch.company_id', $newCompanyId);
        $destBranchId = (int) $destRes->json('branch.id');

        // 4. Dynamically create a Merchant under the new company & origin branch
        $mrcRes = $this->actingAs($this->superAdmin)->withSession($session)->postJson(route('merchants.store'), [
            'company_id' => $newCompanyId,
            'assigned_branch_id' => $originBranchId,
            'business_name' => 'Dynamic Seller BD',
            'owner_name' => 'Rafiqul Islam',
            'business_type' => 'ecommerce',
            'phone' => '01799000011',
            'address' => 'Uttara Sector 11, Dhaka',
            'settlement_cycle' => 'weekly',
            'cod_charge_percent' => '1.00',
            'return_charge_percent' => '0.00',
            'mobile_banking_provider' => 'none',
        ]);
        $mrcRes->assertCreated()
            ->assertJsonPath('merchant.company_id', $newCompanyId)
            ->assertJsonPath('merchant.status', 'active');
        $merchantId = (int) $mrcRes->json('merchant.id');

        // 5. Book a parcel immediately using all 4 dynamically created entities + edited charges
        $this->actingAs($this->superAdmin)->withSession($session)->post(route('parcels.store'), [
            'company_id' => $newCompanyId,
            'origin_branch_id' => $originBranchId,
            'destination_branch_id' => $destBranchId,
            'merchant_id' => $merchantId,
            'parcel_category' => 'electronics',
            'booking_type' => 'express',
            'payment_type' => 'cod',
            'sender_name' => 'Dynamic Seller BD',
            'sender_phone' => '01799000011',
            'sender_address' => 'Uttara Sector 11, Dhaka',
            'receiver_name' => 'Nusrat',
            'receiver_phone' => '01899000022',
            'receiver_address' => 'Zindabazar, Sylhet',
            'product_description' => 'Smartwatch',
            'quantity' => 1,
            'weight_kg' => 1.0,
            'cod_amount' => 3000,
            'charge_form_mode' => 1,
            'manual_charge_fields' => 'delivery_charge',
            'delivery_charge' => '90.00',
        ])->assertRedirect();

        $parcel = Parcel::query()->latest('id')->firstOrFail();
        $this->assertSame($newCompanyId, $parcel->company_id);
        $this->assertSame($originBranchId, $parcel->origin_branch_id);
        $this->assertSame($destBranchId, $parcel->destination_branch_id);
        $this->assertSame($merchantId, $parcel->merchant_id);
        $this->assertSame('90.00', $parcel->charge->delivery_charge);
        $this->assertSame('150.00', $parcel->charge->total_charge); // 90 delivery + 30 express + 30 COD (1% of 3000)

        // Unauthorized Booking Officer cannot call quick-create JSON endpoints
        $officer = User::factory()->create(['company_id' => $this->company->id, 'primary_branch_id' => $this->branch->id]);
        $officer->assignRole('Booking Officer');
        $officerSession = ['2fa_verified_user_id' => $officer->id];

        $this->actingAs($officer)->withSession($officerSession)
            ->postJson(route('companies.store'), ['name' => 'Hack Co', 'code' => 'HCK', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'status' => 'active'])
            ->assertForbidden();
        $this->actingAs($officer)->withSession($officerSession)
            ->postJson(route('branches.store'), ['company_id' => $this->company->id, 'name' => 'Hack Br', 'code' => 'HBR', 'branch_type' => 'main', 'operating_status' => 'active'])
            ->assertForbidden();
        $this->actingAs($officer)->withSession($officerSession)
            ->postJson(route('merchants.store'), ['company_id' => $this->company->id, 'business_name' => 'Hack Mrc', 'owner_name' => 'X', 'business_type' => 'ecommerce', 'phone' => '017', 'address' => 'X', 'settlement_cycle' => 'weekly', 'cod_charge_percent' => 1, 'return_charge_percent' => 0, 'mobile_banking_provider' => 'none'])
            ->assertForbidden();
    }

    public function test_booking_setup_separate_menu_renders_and_supports_crud_for_company_branch_merchant(): void
    {
        $session = ['2fa_verified_user_id' => $this->superAdmin->id];

        // Sidebar shows separate Booking Masters menu and page loads all 3 tabs
        $this->actingAs($this->superAdmin)->withSession($session)
            ->get(route('booking-setup.index', ['tab' => 'companies']))
            ->assertOk()
            ->assertSee('Booking Masters')
            ->assertSee('Company, Branch &amp; Merchant', false)
            ->assertSee($this->company->name);

        $this->actingAs($this->superAdmin)->withSession($session)
            ->get(route('booking-setup.index', ['tab' => 'branches']))
            ->assertOk()
            ->assertSee($this->branch->name);

        $this->actingAs($this->superAdmin)->withSession($session)
            ->get(route('booking-setup.index', ['tab' => 'merchants']))
            ->assertOk()
            ->assertSee($this->merchant->business_name);

        // JSON Show + Update + Delete on Company
        $comp = Company::create(['name' => 'Setup Co', 'code' => 'SET', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'status' => 'active']);
        $this->actingAs($this->superAdmin)->withSession($session)
            ->getJson(route('companies.show', $comp))
            ->assertOk()
            ->assertJsonPath('company.code', 'SET');

        $this->actingAs($this->superAdmin)->withSession($session)
            ->putJson(route('companies.update', $comp), [
                'name' => 'Setup Co Updated',
                'code' => 'SET2',
                'currency' => 'BDT',
                'timezone' => 'Asia/Dhaka',
                'status' => 'active',
            ])
            ->assertOk()
            ->assertJsonPath('company.name', 'Setup Co Updated');

        $this->assertSame('Setup Co Updated', $comp->fresh()->name);

        // JSON Show + Update + Delete on Branch
        $br = Branch::create(['company_id' => $comp->id, 'name' => 'Setup Branch', 'code' => 'SBR-1', 'branch_type' => 'main', 'operating_status' => 'active']);
        $this->actingAs($this->superAdmin)->withSession($session)
            ->getJson(route('branches.show', $br))
            ->assertOk()
            ->assertJsonPath('branch.code', 'SBR-1');

        $this->actingAs($this->superAdmin)->withSession($session)
            ->putJson(route('branches.update', $br), [
                'company_id' => $comp->id,
                'name' => 'Setup Branch Updated',
                'code' => 'SBR-2',
                'branch_type' => 'delivery',
                'operating_status' => 'active',
            ])
            ->assertOk()
            ->assertJsonPath('branch.branch_type', 'delivery');

        $this->assertSame('Setup Branch Updated', $br->fresh()->name);

        // JSON Show + Update + Delete on Merchant
        $mrc = Merchant::create([
            'company_id' => $comp->id,
            'assigned_branch_id' => $br->id,
            'merchant_code' => 'MRC-77001',
            'business_name' => 'Setup Shop',
            'owner_name' => 'Karim',
            'business_type' => 'ecommerce',
            'phone' => '01788000011',
            'address' => 'Banani',
            'mobile_banking_provider' => 'none',
            'settlement_cycle' => 'weekly',
            'cod_charge_percent' => '1.00',
            'return_charge_percent' => '0.00',
            'status' => 'active',
        ]);

        $this->actingAs($this->superAdmin)->withSession($session)
            ->getJson(route('merchants.show', $mrc))
            ->assertOk()
            ->assertJsonPath('merchant.business_name', 'Setup Shop');

        $this->actingAs($this->superAdmin)->withSession($session)
            ->putJson(route('merchants.update', $mrc), [
                'assigned_branch_id' => $br->id,
                'business_name' => 'Setup Shop Updated',
                'owner_name' => 'Karim Updated',
                'business_type' => 'retail',
                'phone' => '01788000022',
                'address' => 'Gulshan 1',
                'mobile_banking_provider' => 'bkash',
                'mobile_banking_number' => '01788000022',
                'settlement_cycle' => 'daily',
                'cod_charge_percent' => '1.50',
                'return_charge_percent' => '0.50',
                'status' => 'suspended',
            ])
            ->assertOk()
            ->assertJsonPath('merchant.business_name', 'Setup Shop Updated')
            ->assertJsonPath('merchant.status', 'suspended');

        // Delete with redirect_to returns straight to booking-setup tab
        $this->actingAs($this->superAdmin)->withSession($session)
            ->delete(route('merchants.destroy', $mrc), ['redirect_to' => route('booking-setup.index', ['tab' => 'merchants'])])
            ->assertRedirect(route('booking-setup.index', ['tab' => 'merchants']));
        $this->assertSoftDeleted('merchants', ['id' => $mrc->id]);

        $this->actingAs($this->superAdmin)->withSession($session)
            ->delete(route('branches.destroy', $br), ['redirect_to' => route('booking-setup.index', ['tab' => 'branches'])])
            ->assertRedirect(route('booking-setup.index', ['tab' => 'branches']));
        $this->assertSoftDeleted('branches', ['id' => $br->id]);

        $this->actingAs($this->superAdmin)->withSession($session)
            ->delete(route('companies.destroy', $comp), ['redirect_to' => route('booking-setup.index', ['tab' => 'companies'])])
            ->assertRedirect(route('booking-setup.index', ['tab' => 'companies']));
        $this->assertSoftDeleted('companies', ['id' => $comp->id]);
    }

    public function test_parcel_edit_view_and_update_support_company_branch_merchant_and_editable_charges(): void
    {
        $session = ['2fa_verified_user_id' => $this->superAdmin->id];

        $branch2 = Branch::create([
            'company_id' => $this->company->id,
            'name' => 'Sylhet Branch',
            'code' => 'SYL-1',
            'branch_type' => 'delivery',
            'operating_status' => 'active',
        ]);

        $merchant2 = Merchant::create([
            'company_id' => $this->company->id,
            'assigned_branch_id' => $branch2->id,
            'merchant_code' => 'MRC-00002',
            'business_name' => 'Beta Store',
            'owner_name' => 'Owner Beta',
            'phone' => '01811000002',
            'address' => 'Zindabazar, Sylhet',
            'cod_charge_percent' => '1.00',
            'status' => 'active',
        ]);

        $promo = PromoCode::create([
            'company_id' => $this->company->id,
            'code' => 'ONEUSE',
            'title' => 'Single Use Promo',
            'discount_type' => 'fixed',
            'discount_value' => '15.00',
            'usage_limit' => 1,
            'is_active' => true,
        ]);

        // Initial booking with promo
        $this->actingAs($this->superAdmin)->withSession($session)->post(route('parcels.store'), [
            'company_id' => $this->company->id,
            'origin_branch_id' => $this->branch->id,
            'merchant_id' => $this->merchant->id,
            'parcel_category' => 'regular',
            'booking_type' => 'regular',
            'payment_type' => 'cod',
            'sender_name' => 'Alpha Store',
            'sender_phone' => '01711000001',
            'sender_address' => 'Banani',
            'receiver_name' => 'Receiver One',
            'receiver_phone' => '01911000099',
            'receiver_address' => 'Mirpur 10',
            'product_description' => 'Jacket',
            'quantity' => 1,
            'weight_kg' => 1.0,
            'cod_amount' => 1000,
            'promo_code' => 'ONEUSE',
        ])->assertRedirect();

        $parcel = Parcel::query()->latest('id')->firstOrFail();

        // Edit page renders all editable fields and quick-add/edit modals
        $this->actingAs($this->superAdmin)->withSession($session)
            ->get(route('parcels.edit', $parcel))
            ->assertOk()
            ->assertSee('name="company_id"', false)
            ->assertSee('name="origin_branch_id"', false)
            ->assertSee('name="merchant_id"', false)
            ->assertSee('name="destination_branch_id"', false)
            ->assertSee('name="delivery_charge"', false)
            ->assertSee('name="total_charge"', false)
            ->assertSee('id="quickAddCompanyModal"', false);

        // Update origin branch, destination branch, merchant, and custom charges while keeping already-used promo
        $this->actingAs($this->superAdmin)->withSession($session)
            ->put(route('parcels.update', $parcel), [
                'company_id' => $this->company->id,
                'origin_branch_id' => $branch2->id,
                'destination_branch_id' => $this->branch->id,
                'merchant_id' => $merchant2->id,
                'parcel_category' => 'electronics',
                'booking_type' => 'express',
                'payment_type' => 'cod',
                'sender_name' => 'Beta Store',
                'sender_phone' => '01811000002',
                'sender_address' => 'Zindabazar, Sylhet',
                'receiver_name' => 'Receiver One',
                'receiver_phone' => '01911000099',
                'receiver_address' => 'Mirpur 10',
                'product_description' => 'Headphones',
                'quantity' => 2,
                'weight_kg' => 2.0,
                'cod_amount' => 2000,
                'promo_code' => 'ONEUSE',
                'charge_form_mode' => 1,
                'manual_charge_fields' => 'pricing_zone,delivery_charge,total_charge',
                'pricing_zone' => 'outside_city',
                'delivery_charge' => '130.00',
                'total_charge' => '140.00',
            ])
            ->assertRedirect(route('parcels.show', $parcel));

        $parcel->refresh()->load('charge');
        $this->assertSame($branch2->id, $parcel->origin_branch_id);
        $this->assertSame($this->branch->id, $parcel->destination_branch_id);
        $this->assertSame($merchant2->id, $parcel->merchant_id);
        $this->assertSame('outside_city', $parcel->charge->pricing_zone);
        $this->assertSame('140.00', $parcel->charge->total_charge);
        $this->assertSame('1860.00', $parcel->charge->merchant_net_payable);
        $this->assertSame(1, $promo->fresh()->used_count);
    }

    public function test_merchant_cannot_override_charges_on_parcel_update_or_access_booking_setup(): void
    {
        $mUser = $this->merchant->user;
        $session = ['2fa_verified_user_id' => $mUser->id];

        $this->actingAs($mUser)->withSession($session)
            ->get(route('booking-setup.index'))
            ->assertForbidden();

        $this->actingAs($mUser)->withSession($session)->post(route('parcels.store'), [
            'parcel_category' => 'regular',
            'booking_type' => 'regular',
            'payment_type' => 'cod',
            'sender_name' => 'Alpha Store',
            'sender_phone' => '01711000001',
            'sender_address' => 'Banani',
            'receiver_name' => 'Customer Z',
            'receiver_phone' => '01911000088',
            'receiver_address' => 'Banani',
            'product_description' => 'Cap',
            'quantity' => 1,
            'weight_kg' => 1.0,
            'cod_amount' => 1000,
        ])->assertRedirect();

        $parcel = Parcel::query()->latest('id')->firstOrFail();

        $this->actingAs($mUser)->withSession($session)->put(route('parcels.update', $parcel), [
            'parcel_category' => 'regular',
            'booking_type' => 'regular',
            'payment_type' => 'cod',
            'sender_name' => 'Alpha Store',
            'sender_phone' => '01711000001',
            'sender_address' => 'Banani',
            'receiver_name' => 'Customer Z',
            'receiver_phone' => '01911000088',
            'receiver_address' => 'Banani',
            'product_description' => 'Cap',
            'quantity' => 1,
            'weight_kg' => 1.0,
            'cod_amount' => 1000,
            'charge_form_mode' => 1,
            'manual_charge_fields' => 'delivery_charge,total_charge',
            'delivery_charge' => '0.00',
            'total_charge' => '0.00',
        ])->assertRedirect(route('parcels.show', $parcel));

        $this->assertSame('70.00', $parcel->fresh()->charge->total_charge);
    }
}
