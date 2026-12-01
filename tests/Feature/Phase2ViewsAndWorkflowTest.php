<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Customer\Models\Customer;
use App\Modules\Merchant\Models\Merchant;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Company;
use App\Modules\Parcel\Models\Parcel;
use Database\Seeders\LocationSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase2ViewsAndWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    public function test_all_phase2_views_render_and_booking_edit_cancel_label_invoice_work(): void
    {
        $company = Company::create(['name' => 'Alpha', 'code' => 'ALP', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'status' => 'active']);
        $branch = Branch::create(['company_id' => $company->id, 'name' => 'Dhaka Main', 'code' => 'DHK-1', 'branch_type' => 'main', 'operating_status' => 'active']);
        $this->seed(LocationSeeder::class);

        $admin = User::factory()->create(['company_id' => $company->id, 'primary_branch_id' => $branch->id]);
        $admin->assignRole('Super Admin');
        $session = ['2fa_verified_user_id' => $admin->id];

        $this->actingAs($admin)->withSession($session)->get(route('merchants.index'))->assertOk();
        $this->actingAs($admin)->withSession($session)->get(route('merchants.create'))->assertOk();
        $this->actingAs($admin)->withSession($session)->get(route('customers.index'))->assertOk();
        $this->actingAs($admin)->withSession($session)->get(route('customers.create'))->assertOk();

        $this->actingAs($admin)->withSession($session)->post(route('customers.store'), [
            'company_id' => $company->id,
            'branch_id' => $branch->id,
            'name' => 'Test Customer',
            'phone' => '01755667788',
            'status' => 'active',
        ])->assertRedirect();

        $customer = Customer::query()->where('phone', '01755667788')->firstOrFail();
        $this->actingAs($admin)->withSession($session)->get(route('customers.show', $customer))->assertOk();
        $this->actingAs($admin)->withSession($session)->get(route('customers.edit', $customer))->assertOk();

        $merchant = Merchant::create([
            'company_id' => $company->id,
            'assigned_branch_id' => $branch->id,
            'merchant_code' => 'MRC-10001',
            'business_name' => 'Test Shop',
            'owner_name' => 'Owner',
            'phone' => '01711110000',
            'address' => 'Banani',
            'status' => 'active',
        ]);
        $this->actingAs($admin)->withSession($session)->get(route('merchants.show', $merchant))->assertOk();
        $this->actingAs($admin)->withSession($session)->get(route('merchants.edit', $merchant))->assertOk();

        $this->actingAs($admin)->withSession($session)->get(route('parcels.index'))->assertOk();
        $this->actingAs($admin)->withSession($session)->get(route('parcels.create'))->assertOk();
        $this->actingAs($admin)->withSession($session)->get(route('parcels.bulk.create'))->assertOk();

        $this->actingAs($admin)->withSession($session)->post(route('parcels.store'), [
            'company_id' => $company->id,
            'origin_branch_id' => $branch->id,
            'merchant_id' => $merchant->id,
            'parcel_category' => 'fashion',
            'booking_type' => 'regular',
            'payment_type' => 'cod',
            'sender_name' => 'Test Shop',
            'sender_phone' => '01711110000',
            'sender_address' => 'Banani',
            'receiver_name' => 'Receiver',
            'receiver_phone' => '01911110000',
            'receiver_address' => 'Uttara Sector 7',
            'product_description' => 'Jacket',
            'quantity' => 1,
            'weight_kg' => 1.5,
            'cod_amount' => 1200,
        ])->assertRedirect();

        $parcel = Parcel::query()->firstOrFail();

        $this->actingAs($admin)->withSession($session)->get(route('parcels.show', $parcel))->assertOk();
        $this->actingAs($admin)->withSession($session)->get(route('parcels.edit', $parcel))->assertOk();
        $this->actingAs($admin)->withSession($session)->get(route('parcels.label', $parcel))->assertOk();
        $this->actingAs($admin)->withSession($session)->get(route('parcels.invoice', $parcel))->assertOk();

        $this->actingAs($admin)->withSession($session)->postJson(route('parcels.estimate'), [
            'weight_kg' => 2,
            'cod_amount' => 1000,
            'payment_type' => 'cod',
            'booking_type' => 'express',
        ])->assertOk()->assertJsonStructure(['total_charge', 'delivery_charge', 'cod_charge']);

        $this->actingAs($admin)->withSession($session)->post(route('parcels.transition', $parcel), [
            'new_status' => 'Received at Origin Branch',
            'remarks' => 'Received at counter',
        ])->assertRedirect(route('parcels.show', $parcel));

        $this->assertSame('Received at Origin Branch', $parcel->fresh()->current_status);

        // Cannot edit once moved past booking/pickup stage
        $this->actingAs($admin)->withSession($session)->get(route('parcels.edit', $parcel))->assertForbidden();

        // Cancel allowed before Out for Delivery
        $this->actingAs($admin)->withSession($session)->post(route('parcels.cancel', $parcel), [
            'cancellation_reason' => 'Merchant requested cancellation',
        ])->assertRedirect(route('parcels.show', $parcel));

        $this->assertSame('Cancelled', $parcel->fresh()->current_status);
        $this->get(route('public.track'))->assertOk();
    }
}
