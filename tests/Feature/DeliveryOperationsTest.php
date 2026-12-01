<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Delivery\Models\DeliveryAssignment;
use App\Modules\Delivery\Models\DeliveryCollection;
use App\Modules\Delivery\Models\ProofOfDelivery;
use App\Modules\Delivery\Services\DeliveryService;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Company;
use App\Modules\Parcel\Services\ParcelBookingService;
use App\Modules\Parcel\Services\ParcelStateMachine;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class DeliveryOperationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    public function test_full_delivery_otp_pod_gps_collection_and_redelivery_prevention(): void
    {
        $company = Company::create(['name' => 'Alpha', 'code' => 'ALP', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'status' => 'active']);
        $branch = Branch::create(['company_id' => $company->id, 'name' => 'Dhaka Main', 'code' => 'DHK-1', 'branch_type' => 'main', 'operating_status' => 'active']);

        $manager = User::factory()->create(['company_id' => $company->id, 'primary_branch_id' => $branch->id]);
        $manager->assignRole('Delivery Manager');

        $rider1 = User::factory()->create(['company_id' => $company->id, 'primary_branch_id' => $branch->id]);
        $rider1->assignRole('Delivery Man');

        $rider2 = User::factory()->create(['company_id' => $company->id, 'primary_branch_id' => $branch->id]);
        $rider2->assignRole('Delivery Man');

        /** @var ParcelBookingService $booking */
        $booking = app(ParcelBookingService::class);
        $fsm = app(ParcelStateMachine::class);

        $parcel = $booking->book([
            'company_id' => $company->id,
            'origin_branch_id' => $branch->id,
            'destination_branch_id' => $branch->id,
            'sender_name' => 'Sender',
            'sender_phone' => '01711111111',
            'sender_address' => 'Banani',
            'receiver_name' => 'Tasnim',
            'receiver_phone' => '01811111111',
            'receiver_address' => 'Uttara Sector 7',
            'product_description' => 'Headphones',
            'payment_type' => 'cod',
            'cod_amount' => 1800,
        ], $manager);

        $fsm->transition($parcel, 'Received at Origin Branch', $manager, ['branch_id' => $branch->id]);

        $mgrSession = ['2fa_verified_user_id' => $manager->id];
        $this->actingAs($manager)->withSession($mgrSession)->get(route('deliveries.assign.form'))->assertOk();

        // Bulk assign
        $assignResp = $this->actingAs($manager)->withSession($mgrSession)->post(route('deliveries.bulk-assign'), [
            'delivery_agent_id' => $rider1->id,
            'parcel_ids' => [$parcel->id],
            'scheduled_date' => now()->toDateString(),
            'route_name' => 'Uttara Route',
            'delivery_commission' => 30,
        ]);
        $assignResp->assertRedirect(route('deliveries.index'));

        $otps = $assignResp->getSession()->get('delivery_otps_once');
        $plainOtp = $otps[0]['otp'];
        $this->assertMatchesRegularExpression('/^\d{6}$/', $plainOtp);

        $assignment = DeliveryAssignment::query()->firstOrFail();
        $this->assertNotSame($plainOtp, DB::table('delivery_assignments')->where('id', $assignment->id)->value('otp_hash'));
        $this->assertSame('Delivery Assigned', $parcel->fresh()->current_status);

        // Agent 2 cannot view or access Agent 1's assigned parcel or delivery
        $r2Session = ['2fa_verified_user_id' => $rider2->id];
        $this->actingAs($rider2)->withSession($r2Session)->get(route('deliveries.show', $assignment))->assertForbidden();
        $this->actingAs($rider2)->withSession($r2Session)->get(route('parcels.show', $parcel))->assertForbidden();

        // Cannot confirm delivery BEFORE Out for Delivery
        $r1Session = ['2fa_verified_user_id' => $rider1->id];
        $this->actingAs($rider1)->withSession($r1Session)->post(route('deliveries.confirm', $assignment), [
            'outcome' => 'delivered',
            'otp' => $plainOtp,
            'receiver_name' => 'Tasnim',
        ])->assertSessionHasErrors('delivery');

        // Start Out for Delivery
        $this->actingAs($rider1)->withSession($r1Session)->post(route('deliveries.out-for-delivery', $assignment))->assertSessionHasNoErrors();
        $this->assertSame('Out for Delivery', $parcel->fresh()->current_status);

        // Wrong OTP rejected
        $this->actingAs($rider1)->withSession($r1Session)->post(route('deliveries.confirm', $assignment), [
            'outcome' => 'delivered',
            'otp' => '000000',
            'receiver_name' => 'Tasnim',
        ])->assertSessionHasErrors('delivery');

        // Valid OTP + GPS + Signature confirms delivery & COD collection
        $this->actingAs($rider1)->withSession($r1Session)->post(route('deliveries.confirm', $assignment), [
            'outcome' => 'delivered',
            'otp' => $plainOtp,
            'receiver_name' => 'Tasnim',
            'receiver_relation' => 'Self',
            'collected_amount' => '1800.00',
            'signature_data' => 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==',
            'latitude' => '23.8759000',
            'longitude' => '90.3795000',
            'idempotency_key' => (string) Str::uuid(),
        ])->assertRedirect(route('deliveries.show', $assignment));

        $this->assertSame('Delivered', $parcel->fresh()->current_status);
        $this->assertDatabaseHas('proof_of_deliveries', [
            'delivery_assignment_id' => $assignment->id,
            'receiver_name' => 'Tasnim',
            'otp_verified' => 1,
        ]);
        $this->assertDatabaseHas('delivery_collections', [
            'parcel_id' => $parcel->id,
            'delivery_agent_id' => $rider1->id,
            'collected_amount' => '1800.00',
            'status' => 'held_by_agent',
        ]);

        // Cannot deliver a delivered parcel again
        $this->actingAs($rider1)->withSession($r1Session)->post(route('deliveries.confirm', $assignment), [
            'outcome' => 'delivered',
            'otp' => $plainOtp,
            'receiver_name' => 'Tasnim',
        ])->assertSessionHasErrors('delivery');

        // Delivery Man dashboard displays real metrics
        $this->actingAs($rider1)->withSession($r1Session)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Delivery Rider Dashboard')
            ->assertSee('1,800.00')
            ->assertSee('Assigned Parcels');
    }

    public function test_failed_delivery_reattempt_reassignment_and_partial_cod(): void
    {
        $company = Company::create(['name' => 'Alpha', 'code' => 'ALP', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'status' => 'active']);
        $branch = Branch::create(['company_id' => $company->id, 'name' => 'Dhaka Main', 'code' => 'DHK-1', 'branch_type' => 'main', 'operating_status' => 'active']);

        $manager = User::factory()->create(['company_id' => $company->id, 'primary_branch_id' => $branch->id]);
        $manager->assignRole('Delivery Manager');

        $rider1 = User::factory()->create(['company_id' => $company->id, 'primary_branch_id' => $branch->id]);
        $rider1->assignRole('Delivery Man');

        $rider2 = User::factory()->create(['company_id' => $company->id, 'primary_branch_id' => $branch->id]);
        $rider2->assignRole('Delivery Man');

        $parcel = app(ParcelBookingService::class)->book([
            'company_id' => $company->id,
            'origin_branch_id' => $branch->id,
            'destination_branch_id' => $branch->id,
            'sender_name' => 'Sender',
            'sender_phone' => '01711111111',
            'sender_address' => 'Banani',
            'receiver_name' => 'Nabil',
            'receiver_phone' => '01822222222',
            'receiver_address' => 'Mirpur 10',
            'product_description' => 'Shoes & Socks',
            'payment_type' => 'cod',
            'cod_amount' => 2000,
        ], $manager);

        app(ParcelStateMachine::class)->transition($parcel, 'Received at Origin Branch', $manager, ['branch_id' => $branch->id]);

        /** @var DeliveryService $deliveryService */
        $deliveryService = app(DeliveryService::class);
        $res = $deliveryService->assign($parcel, $rider1, $manager);
        $assignment = $res['assignment'];

        $deliveryService->markOutForDelivery($assignment, $rider1);

        // Fail attempt #1
        $r1Session = ['2fa_verified_user_id' => $rider1->id];
        $this->actingAs($rider1)->withSession($r1Session)->post(route('deliveries.fail', $assignment), [
            'failed_reason' => 'Customer Not Available',
            'remarks' => 'Door locked at 3 PM',
        ])->assertSessionHasNoErrors();

        $this->assertSame('Delivery Failed', $parcel->fresh()->current_status);
        $this->assertSame(1, $assignment->fresh()->attempt_count);

        // Schedule reattempt
        $this->actingAs($rider1)->withSession($r1Session)->post(route('deliveries.reattempt', $assignment), [
            'scheduled_date' => now()->addDay()->toDateString(),
            'notes' => 'Retry tomorrow morning',
        ])->assertSessionHasNoErrors();
        $this->assertSame('Reattempt Scheduled', $parcel->fresh()->current_status);

        // Reassign to Rider 2
        $mgrSession = ['2fa_verified_user_id' => $manager->id];
        $reassignResp = $this->actingAs($manager)->withSession($mgrSession)->post(route('deliveries.reassign', $assignment), [
            'delivery_agent_id' => $rider2->id,
            'scheduled_date' => now()->addDay()->toDateString(),
        ]);
        $reassignResp->assertRedirect();
        $newOtp = $reassignResp->getSession()->get('delivery_otps_once')[0]['otp'];

        $this->assertFalse($assignment->fresh()->is_active);
        $newAssignment = DeliveryAssignment::query()->where('parcel_id', $parcel->id)->where('is_active', true)->firstOrFail();
        $this->assertSame($rider2->id, $newAssignment->delivery_agent_id);

        // Rider 2 starts out for delivery & records Partial Delivery
        $deliveryService->markOutForDelivery($newAssignment, $rider2);
        $pod = $deliveryService->confirmDelivery($newAssignment->fresh(), $rider2, [
            'outcome' => 'partial_delivered',
            'otp' => $newOtp,
            'receiver_name' => 'Nabil',
            'collected_amount' => '1200.00',
        ]);

        $this->assertInstanceOf(ProofOfDelivery::class, $pod);
        $this->assertSame('Partial Delivered', $parcel->fresh()->current_status);
        $collection = DeliveryCollection::query()->where('parcel_id', $parcel->id)->firstOrFail();
        $this->assertSame('partial', $collection->collection_type);
        $this->assertSame('1200.00', $collection->collected_amount);
    }
}
