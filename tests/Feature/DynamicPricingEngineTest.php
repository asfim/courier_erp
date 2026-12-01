<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Merchant\Models\Merchant;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Company;
use App\Modules\Parcel\Services\ParcelBookingService;
use App\Modules\Pricing\Models\MerchantPricing;
use App\Modules\Pricing\Models\PricingRule;
use App\Modules\Pricing\Models\PromoCode;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DynamicPricingEngineTest extends TestCase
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

        $companyAdminA = User::factory()->create(['company_id' => $companyA->id, 'primary_branch_id' => $branchA->id]);
        $companyAdminA->assignRole('Company Admin');

        $companyAdminB = User::factory()->create(['company_id' => $companyB->id, 'primary_branch_id' => $branchB->id]);
        $companyAdminB->assignRole('Company Admin');

        $accountsMgrA = User::factory()->create(['company_id' => $companyA->id, 'primary_branch_id' => $branchA->id]);
        $accountsMgrA->assignRole('Accounts Manager');

        $riderA = User::factory()->create(['company_id' => $companyA->id, 'primary_branch_id' => $branchA->id]);
        $riderA->assignRole('Delivery Man');

        $merchantUserA = User::factory()->create(['company_id' => $companyA->id, 'primary_branch_id' => $branchA->id, 'user_type' => 'merchant']);
        $merchantUserA->assignRole('Merchant');

        $merchantA = Merchant::create([
            'company_id' => $companyA->id,
            'assigned_branch_id' => $branchA->id,
            'user_id' => $merchantUserA->id,
            'merchant_code' => 'MRC-PR01',
            'business_name' => 'Gadget Hub BD',
            'owner_name' => 'Gadget Owner',
            'business_type' => 'ecommerce',
            'phone' => '01722000001',
            'email' => 'gadget@test.local',
            'address' => 'Mirpur, Dhaka',
            'cod_charge_percent' => '1.00',
            'status' => 'active',
        ]);

        return compact('companyA', 'companyB', 'branchA', 'branchB', 'companyAdminA', 'companyAdminB', 'accountsMgrA', 'riderA', 'merchantUserA', 'merchantA');
    }

    public function test_priority_weight_slab_and_addon_surcharges_resolve_and_freeze_snapshot(): void
    {
        $env = $this->seedEnvironment();

        // Lower-priority generic rule
        PricingRule::create([
            'company_id' => $env['companyA']->id,
            'zone_type' => 'inside_city',
            'name' => 'Standard Inside City',
            'min_weight_kg' => 0,
            'max_weight_kg' => 10,
            'base_weight_kg' => 1,
            'base_charge' => '70.00',
            'extra_kg_charge' => '18.00',
            'priority' => 100,
            'is_active' => true,
        ]);

        // Higher-priority specific electronics express slab
        $slabRule = PricingRule::create([
            'company_id' => $env['companyA']->id,
            'zone_type' => 'inside_city',
            'booking_type' => 'express',
            'parcel_category' => 'electronics',
            'name' => 'Express Electronics 2-10KG Slab',
            'min_weight_kg' => 2,
            'max_weight_kg' => 10,
            'base_weight_kg' => 2,
            'base_charge' => '140.00',
            'extra_kg_charge' => '25.00',
            'cod_charge_percent' => '1.50',
            'fragile_charge' => '30.00',
            'express_charge' => '40.00',
            'packaging_charge' => '25.00',
            'insurance_percent' => '2.00',
            'priority' => 250,
            'is_active' => true,
        ]);

        /** @var ParcelBookingService $booking */
        $booking = app(ParcelBookingService::class);
        $parcel = $booking->book([
            'company_id' => $env['companyA']->id,
            'origin_branch_id' => $env['branchA']->id,
            'merchant_id' => $env['merchantA']->id,
            'parcel_category' => 'electronics',
            'booking_type' => 'express',
            'payment_type' => 'cod',
            'sender_name' => 'Gadget Hub BD',
            'sender_phone' => '01722000001',
            'sender_address' => 'Mirpur',
            'receiver_name' => 'Sadia',
            'receiver_phone' => '01822000001',
            'receiver_address' => 'Gulshan',
            'product_description' => 'Wireless Speaker',
            'weight_kg' => 3.0,
            'product_value' => 2000,
            'cod_amount' => 1000,
            'is_fragile' => true,
            'packaging_required' => true,
            'insurance_required' => true,
        ], $env['companyAdminA']);

        $charge = $parcel->charge;
        // 140 base (2kg) + 25 extra (1kg) + 15 COD (1.5% of 1000) + 30 fragile + 40 express + 25 packaging + 40 insurance (2% of 2000) = 315.00
        $this->assertSame($slabRule->id, $charge->pricing_rule_id);
        $this->assertSame('140.00', $charge->delivery_charge);
        $this->assertSame('25.00', $charge->extra_weight_charge);
        $this->assertSame('15.00', $charge->cod_charge);
        $this->assertSame('30.00', $charge->fragile_charge);
        $this->assertSame('40.00', $charge->express_charge);
        $this->assertSame('25.00', $charge->packaging_charge);
        $this->assertSame('40.00', $charge->insurance_charge);
        $this->assertSame('315.00', $charge->total_charge);
        $this->assertSame('685.00', $charge->merchant_net_payable);

        // Mutating or deleting the pricing rule afterward must never alter booked parcel snapshot
        $slabRule->update(['base_charge' => '500.00']);
        $slabRule->delete();

        $this->assertSame('315.00', $parcel->fresh()->charge->total_charge);
    }

    public function test_merchant_contract_override_and_promo_code_usage_limits(): void
    {
        $env = $this->seedEnvironment();

        // Merchant fallback default + general rule overridden by MerchantPricing
        $env['merchantA']->update(['default_inside_city_charge' => '100.00']);

        PricingRule::create([
            'company_id' => $env['companyA']->id,
            'zone_type' => 'inside_city',
            'name' => 'General Inside City',
            'min_weight_kg' => 0,
            'base_weight_kg' => 1,
            'base_charge' => '80.00',
            'extra_kg_charge' => '20.00',
            'priority' => 100,
            'is_active' => true,
        ]);

        $override = MerchantPricing::create([
            'company_id' => $env['companyA']->id,
            'merchant_id' => $env['merchantA']->id,
            'zone_type' => 'inside_city',
            'base_charge' => '50.00',
            'extra_kg_charge' => '10.00',
            'cod_charge_percent' => '0.50',
            'discount_percent' => '10.00',
            'is_active' => true,
        ]);

        $promo = PromoCode::create([
            'company_id' => $env['companyA']->id,
            'code' => 'SAVE20',
            'title' => '20% Off Promo',
            'discount_type' => 'percentage',
            'discount_value' => '20.00',
            'max_discount_amount' => '15.00',
            'usage_limit' => 1,
            'is_active' => true,
        ]);

        // Book via HTTP form with promo code
        $adminSession = ['2fa_verified_user_id' => $env['companyAdminA']->id];
        $res = $this->actingAs($env['companyAdminA'])->withSession($adminSession)->post(route('parcels.store'), [
            'company_id' => $env['companyA']->id,
            'origin_branch_id' => $env['branchA']->id,
            'merchant_id' => $env['merchantA']->id,
            'parcel_category' => 'regular',
            'booking_type' => 'regular',
            'payment_type' => 'cod',
            'sender_name' => 'Gadget Hub BD',
            'sender_phone' => '01722000001',
            'sender_address' => 'Mirpur',
            'receiver_name' => 'Tariq',
            'receiver_phone' => '01911000001',
            'receiver_address' => 'Dhanmondi',
            'product_description' => 'Mouse',
            'quantity' => 1,
            'weight_kg' => 2.0,
            'cod_amount' => 1000,
            'promo_code' => 'save20',
        ]);

        $parcel = $env['merchantA']->parcels()->latest('id')->firstOrFail();
        $res->assertRedirect(route('parcels.show', $parcel));

        $charge = $parcel->charge;
        // Delivery = 50 + 10 = 60; COD = 0.5% * 1000 = 5 => Gross = 65.00
        // Contract discount = 10% of 60 = 6.00
        // Promo discount = 20% of 65 = 13.00 (below cap 15.00) -> Total discount = 19.00
        // Total charge = 65 - 19 = 46.00; Net payable = 1000 - 46 = 954.00
        $this->assertSame($override->id, $charge->merchant_pricing_id);
        $this->assertSame('50.00', $charge->delivery_charge);
        $this->assertSame('10.00', $charge->extra_weight_charge);
        $this->assertSame('5.00', $charge->cod_charge);
        $this->assertSame('19.00', $charge->discount_amount);
        $this->assertSame('SAVE20', $charge->promo_code);
        $this->assertSame('46.00', $charge->total_charge);
        $this->assertSame('954.00', $charge->merchant_net_payable);
        $this->assertSame(1, $promo->fresh()->used_count);

        // Second attempt with exhausted promo code is rejected cleanly
        $this->actingAs($env['companyAdminA'])->withSession($adminSession)->post(route('parcels.store'), [
            'company_id' => $env['companyA']->id,
            'origin_branch_id' => $env['branchA']->id,
            'merchant_id' => $env['merchantA']->id,
            'parcel_category' => 'regular',
            'booking_type' => 'regular',
            'payment_type' => 'cod',
            'sender_name' => 'Gadget Hub BD',
            'sender_phone' => '01722000001',
            'sender_address' => 'Mirpur',
            'receiver_name' => 'Tariq 2',
            'receiver_phone' => '01911000002',
            'receiver_address' => 'Dhanmondi',
            'product_description' => 'Keyboard',
            'quantity' => 1,
            'weight_kg' => 1.0,
            'cod_amount' => 500,
            'promo_code' => 'SAVE20',
        ])->assertSessionHasErrors('promo_code');
    }

    public function test_pricing_crud_permissions_and_cross_company_isolation(): void
    {
        $env = $this->seedEnvironment();

        $adminASess = ['2fa_verified_user_id' => $env['companyAdminA']->id];
        $adminBSess = ['2fa_verified_user_id' => $env['companyAdminB']->id];
        $accASess = ['2fa_verified_user_id' => $env['accountsMgrA']->id];
        $riderSess = ['2fa_verified_user_id' => $env['riderA']->id];
        $mrcSess = ['2fa_verified_user_id' => $env['merchantUserA']->id];

        // Company Admin A manages pricing rules, merchant overrides, and promos
        $this->actingAs($env['companyAdminA'])->withSession($adminASess)->get(route('pricing.index'))->assertOk();
        $this->actingAs($env['companyAdminA'])->withSession($adminASess)->post(route('pricing.rules.store'), [
            'name' => 'Alpha Base Rate',
            'zone_type' => 'inside_city',
            'min_weight_kg' => 0,
            'base_weight_kg' => 1,
            'base_charge' => 65,
            'extra_kg_charge' => 15,
            'priority' => 150,
        ])->assertRedirect();

        $ruleA = PricingRule::query()->firstOrFail();

        $this->actingAs($env['companyAdminA'])->withSession($adminASess)->post(route('pricing.promos.store'), [
            'code' => 'ALP10',
            'title' => 'Alpha Promo',
            'discount_type' => 'fixed',
            'discount_value' => 10,
        ])->assertRedirect();
        $promoA = PromoCode::query()->firstOrFail();

        // Simulator JSON works for pricing.view users (Accounts Manager)
        $this->actingAs($env['accountsMgrA'])->withSession($accASess)->get(route('pricing.index'))->assertOk();
        $this->actingAs($env['accountsMgrA'])->withSession($accASess)->postJson(route('pricing.simulate'), [
            'zone_type' => 'inside_city',
            'weight_kg' => 2.0,
            'cod_amount' => 1000,
        ])->assertOk()->assertJsonPath('delivery_charge', '65.00');

        // Accounts Manager (pricing.view only) cannot create/delete rules or promos
        $this->actingAs($env['accountsMgrA'])->withSession($accASess)->post(route('pricing.rules.store'), [
            'name' => 'Blocked Rule',
            'min_weight_kg' => 0,
            'base_weight_kg' => 1,
            'base_charge' => 50,
            'extra_kg_charge' => 10,
            'priority' => 100,
        ])->assertForbidden();
        $this->actingAs($env['accountsMgrA'])->withSession($accASess)->delete(route('pricing.promos.destroy', $promoA))->assertForbidden();

        // Delivery Man and Merchant are blocked from pricing admin console
        $this->actingAs($env['riderA'])->withSession($riderSess)->get(route('pricing.index'))->assertForbidden();
        $this->actingAs($env['merchantUserA'])->withSession($mrcSess)->get(route('pricing.index'))->assertForbidden();

        // Company Admin B is strictly isolated from Company A's rules & promos
        $this->actingAs($env['companyAdminB'])->withSession($adminBSess)->put(route('pricing.rules.update', $ruleA), ['toggle_active' => 1])->assertForbidden();
        $this->actingAs($env['companyAdminB'])->withSession($adminBSess)->delete(route('pricing.rules.destroy', $ruleA))->assertForbidden();
        $this->actingAs($env['companyAdminB'])->withSession($adminBSess)->post(route('pricing.promos.toggle', $promoA))->assertForbidden();
        $this->actingAs($env['companyAdminB'])->withSession($adminBSess)->delete(route('pricing.promos.destroy', $promoA))->assertForbidden();
    }
}
