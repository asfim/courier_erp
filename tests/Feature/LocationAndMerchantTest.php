<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Location\Models\Area;
use App\Modules\Location\Models\DeliveryZone;
use App\Modules\Location\Models\District;
use App\Modules\Location\Models\Division;
use App\Modules\Location\Models\Upazila;
use App\Modules\Merchant\Models\Merchant;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Company;
use Database\Seeders\LocationSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LocationAndMerchantTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    public function test_location_hierarchy_and_cascading_ajax_endpoints(): void
    {
        $company = Company::create(['name' => 'Alpha', 'code' => 'ALP', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'status' => 'active']);
        $branch = Branch::create(['company_id' => $company->id, 'name' => 'Dhaka Main', 'code' => 'DHK', 'branch_type' => 'main', 'operating_status' => 'active']);
        $this->seed(LocationSeeder::class);

        $admin = User::factory()->create(['company_id' => $company->id, 'primary_branch_id' => $branch->id]);
        $admin->assignRole('Super Admin');
        $session = ['2fa_verified_user_id' => $admin->id];

        $this->actingAs($admin)->withSession($session)->get(route('locations.index'))->assertOk();

        $division = Division::query()->where('code', 'DIV-DHK')->firstOrFail();
        $district = District::query()->where('code', 'DIST-DHK')->firstOrFail();
        $upazila = Upazila::query()->where('code', 'UPZ-GUL')->firstOrFail();

        $this->actingAs($admin)->withSession($session)
            ->getJson(route('locations.ajax.districts', $division))
            ->assertOk()
            ->assertJsonFragment(['name' => 'Dhaka']);

        $this->actingAs($admin)->withSession($session)
            ->getJson(route('locations.ajax.upazilas', $district))
            ->assertOk()
            ->assertJsonFragment(['name' => 'Gulshan']);

        $this->actingAs($admin)->withSession($session)
            ->getJson(route('locations.ajax.areas', $upazila))
            ->assertOk()
            ->assertJsonFragment(['name' => 'Banani']);

        $this->actingAs($admin)->withSession($session)
            ->post(route('locations.zones.store'), [
                'company_id' => $company->id,
                'name' => 'Express Metro',
                'code' => 'EXP-M',
                'zone_type' => 'inside_city',
                'default_branch_id' => $branch->id,
                'base_charge_1kg' => 80,
                'extra_kg_charge' => 20,
                'status' => 'active',
            ])->assertRedirect();

        $zone = DeliveryZone::query()->where('code', 'EXP-M')->firstOrFail();

        $this->actingAs($admin)->withSession($session)
            ->post(route('locations.areas.store'), [
                'upazila_id' => $upazila->id,
                'delivery_zone_id' => $zone->id,
                'branch_id' => $branch->id,
                'name' => 'Baridhara DOHS',
                'postal_code' => '1206',
                'status' => 'active',
            ])->assertRedirect();

        $this->assertTrue(Area::query()->where('name', 'Baridhara DOHS')->exists());
    }

    public function test_merchant_registration_approval_portal_creation_and_isolation(): void
    {
        $company = Company::create(['name' => 'Alpha', 'code' => 'ALP', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'status' => 'active']);
        $branch = Branch::create(['company_id' => $company->id, 'name' => 'Dhaka Main', 'code' => 'DHK', 'branch_type' => 'main', 'operating_status' => 'active']);

        $admin = User::factory()->create(['company_id' => $company->id, 'primary_branch_id' => $branch->id]);
        $admin->assignRole('Company Admin');
        $session = ['2fa_verified_user_id' => $admin->id];

        $this->actingAs($admin)->withSession($session)->post(route('merchants.store'), [
            'company_id' => $company->id,
            'assigned_branch_id' => $branch->id,
            'business_name' => 'Urban Fashion BD',
            'owner_name' => 'Tariq Hasan',
            'business_type' => 'ecommerce',
            'phone' => '01711112222',
            'email' => 'urban@merchant.test',
            'address' => 'Banani Road 11, Dhaka',
            'mobile_banking_provider' => 'bkash',
            'mobile_banking_number' => '01711112222',
            'settlement_cycle' => 'weekly',
            'cod_charge_percent' => 1.00,
            'return_charge_percent' => 0.00,
            'create_portal_user' => 1,
            'portal_password' => 'Merchant@123',
        ])->assertRedirect();

        $merchantA = Merchant::query()->where('business_name', 'Urban Fashion BD')->firstOrFail();
        $this->assertSame('active', $merchantA->status);
        $this->assertNotNull($merchantA->user_id);

        $userB = User::factory()->create(['company_id' => $company->id, 'user_type' => 'merchant']);
        $userB->assignRole('Merchant');
        $merchantB = Merchant::create([
            'company_id' => $company->id,
            'assigned_branch_id' => $branch->id,
            'user_id' => $userB->id,
            'merchant_code' => 'MRC-99999',
            'business_name' => 'Gadget Mart BD',
            'owner_name' => 'Nabil',
            'business_type' => 'retail',
            'phone' => '01822223333',
            'address' => 'Mirpur 10',
            'status' => 'active',
        ]);

        // Merchant A user cannot view or edit Merchant B
        $merchantAUser = $merchantA->user;
        $this->actingAs($merchantAUser)->withSession(['2fa_verified_user_id' => $merchantAUser->id])
            ->get(route('merchants.show', $merchantB))
            ->assertForbidden();
    }
}
