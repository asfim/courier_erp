<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Merchant\Models\Merchant;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Company;
use App\Modules\Parcel\Services\ParcelBookingService;
use App\Modules\Pickup\Models\PickupRequest;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PickupWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    public function test_full_pickup_workflow_with_hashed_otp_verification_and_agent_isolation(): void
    {
        $company = Company::create(['name' => 'Alpha', 'code' => 'ALP', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'status' => 'active']);
        $branch = Branch::create(['company_id' => $company->id, 'name' => 'Dhaka Main', 'code' => 'DHK-1', 'branch_type' => 'main', 'operating_status' => 'active']);

        $manager = User::factory()->create(['company_id' => $company->id, 'primary_branch_id' => $branch->id]);
        $manager->assignRole('Pickup Manager');

        $agent1 = User::factory()->create(['company_id' => $company->id, 'primary_branch_id' => $branch->id]);
        $agent1->assignRole('Pickup Agent');

        $agent2 = User::factory()->create(['company_id' => $company->id, 'primary_branch_id' => $branch->id]);
        $agent2->assignRole('Pickup Agent');

        $mUser = User::factory()->create(['company_id' => $company->id, 'user_type' => 'merchant']);
        $mUser->assignRole('Merchant');
        $merchant = Merchant::create([
            'company_id' => $company->id,
            'assigned_branch_id' => $branch->id,
            'user_id' => $mUser->id,
            'merchant_code' => 'MRC-00010',
            'business_name' => 'Fashion Loft',
            'owner_name' => 'Sadia',
            'phone' => '01712345678',
            'address' => 'Banani Road 4',
            'status' => 'active',
        ]);

        /** @var ParcelBookingService $booking */
        $booking = app(ParcelBookingService::class);
        $parcel = $booking->book([
            'company_id' => $company->id,
            'origin_branch_id' => $branch->id,
            'merchant_id' => $merchant->id,
            'sender_name' => 'Fashion Loft',
            'sender_phone' => '01712345678',
            'sender_address' => 'Banani',
            'receiver_name' => 'Nadia',
            'receiver_phone' => '01812345678',
            'receiver_address' => 'Dhanmondi',
            'product_description' => 'Kurti',
        ], $mUser, 'merchant_portal');

        // 1. Merchant submits pickup request
        $mSession = ['2fa_verified_user_id' => $mUser->id];
        $this->actingAs($mUser)->withSession($mSession)->get(route('pickups.create'))->assertOk();
        $this->actingAs($mUser)->withSession($mSession)->post(route('pickups.store'), [
            'pickup_address' => 'Banani Road 4',
            'pickup_area' => 'Banani',
            'contact_name' => 'Sadia',
            'contact_phone' => '01712345678',
            'scheduled_date' => now()->toDateString(),
            'estimated_parcel_count' => 1,
            'parcel_ids' => [$parcel->id],
        ])->assertRedirect();

        $pickup = PickupRequest::query()->firstOrFail();
        $this->assertSame('pending', $pickup->status);
        $this->assertSame('Pickup Requested', $parcel->fresh()->current_status);

        // 2. Pickup Manager approves & assigns Agent 1
        $mgrSession = ['2fa_verified_user_id' => $manager->id];
        $this->actingAs($manager)->withSession($mgrSession)->post(route('pickups.approve', $pickup))->assertRedirect();
        $this->assertSame('approved', $pickup->fresh()->status);

        $assignResp = $this->actingAs($manager)->withSession($mgrSession)->post(route('pickups.assign', $pickup), [
            'pickup_agent_id' => $agent1->id,
            'route_name' => 'Banani-Gulshan Loop',
        ]);
        $assignResp->assertRedirect();
        $plainOtp = $assignResp->getSession()->get('pickup_otp_once');
        $this->assertMatchesRegularExpression('/^\d{6}$/', $plainOtp);

        // Verify OTP is never stored in plaintext
        $rawHash = DB::table('pickup_requests')->where('id', $pickup->id)->value('otp_hash');
        $this->assertNotSame($plainOtp, $rawHash);

        // Agent 2 cannot view or complete Agent 1's pickup
        $a2Session = ['2fa_verified_user_id' => $agent2->id];
        $this->actingAs($agent2)->withSession($a2Session)->get(route('pickups.show', $pickup))->assertForbidden();

        // Wrong OTP rejected
        $a1Session = ['2fa_verified_user_id' => $agent1->id];
        $this->actingAs($agent1)->withSession($a1Session)->post(route('pickups.complete', $pickup), [
            'otp' => '999999',
            'actual_parcel_count' => 1,
            'verified_weight_kg' => 1.2,
        ])->assertSessionHasErrors('otp');

        // Valid OTP completes pickup & transitions linked parcel
        $this->actingAs($agent1)->withSession($a1Session)->post(route('pickups.complete', $pickup), [
            'otp' => $plainOtp,
            'actual_parcel_count' => 1,
            'verified_weight_kg' => 1.2,
            'pickup_commission' => 25.00,
        ])->assertSessionHasNoErrors();

        $this->assertSame('picked_up', $pickup->fresh()->status);
        $this->assertSame('Picked Up', $parcel->fresh()->current_status);

        // Origin branch receiving completes workflow
        $this->actingAs($manager)->withSession($mgrSession)->post(route('pickups.receive-branch', $pickup))->assertSessionHasNoErrors();
        $this->assertSame('received_at_branch', $pickup->fresh()->status);
        $this->assertSame('Received at Origin Branch', $parcel->fresh()->current_status);
    }
}
